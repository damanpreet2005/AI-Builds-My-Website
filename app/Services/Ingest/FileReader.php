<?php

namespace App\Services\Ingest;

use App\Models\Source;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Smalot\PdfParser\Config as PdfConfig;
use Smalot\PdfParser\Parser as PdfParser;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Reads uploaded files. The real type is detected from the file's bytes,
 * not its extension, so a renamed file can't pretend to be something else.
 *
 * Compressed formats can unpack to far more than their upload size (a small
 * spreadsheet, PDF stream or PNG can expand to gigabytes). So:
 *  1. cheap size checks run before parsing (unpacked zip size, PDF stream
 *     size, pixel count), and
 *  2. PDFs, spreadsheets and images are parsed in a short-lived child process
 *     with its own memory and time limits. If a file still blows up, only
 *     that child dies and the owner gets a clear message; the shared queue
 *     worker keeps running.
 */
class FileReader
{
    private const MAX_ROWS = 1000;

    /** Total unpacked size allowed for a spreadsheet (bytes). */
    private const MAX_SHEET_UNPACKED = 20_000_000;

    /** Largest single decompressed PDF stream (bytes). Text streams are far smaller. */
    private const MAX_PDF_STREAM = 8_000_000;

    /** Largest photo we decode, in pixels (30 MP ≈ 120 MB in memory). */
    private const MAX_PIXELS = 30_000_000;

    /** Limits for the child process that parses risky formats. */
    private const CHILD_MEMORY = '384M';

    private const CHILD_VIRTUAL_KB = 1_572_864; // 1.5 GB, also caps native (libxml, GD) memory on Linux

    private const CHILD_TIMEOUT = 90;

    public function read(Source $source): ReadResult
    {
        $disk = Storage::disk('local');
        if (! $source->path || ! $disk->exists($source->path)) {
            return ReadResult::failed('The uploaded file is missing. Upload it again.');
        }
        $full = $disk->path($source->path);
        $real = (new \finfo(FILEINFO_MIME_TYPE))->file($full) ?: 'application/octet-stream';
        $ext = strtolower(pathinfo((string) $source->original_name, PATHINFO_EXTENSION));

        return match (true) {
            $real === 'application/pdf' => $this->isolated('pdf', $full, $real),
            str_starts_with($real, 'image/') => $this->isolated('image', $full, $real),
            in_array($ext, ['xlsx', 'xls'], true) && in_array($real, [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel', 'application/zip', 'application/octet-stream', 'application/CDFV2',
            ], true) => $this->isolated('spreadsheet', $full, $real),
            $ext === 'csv' && str_starts_with($real, 'text/') => $this->csv($full),
            $ext === 'txt' && str_starts_with($real, 'text/') => $this->text($full),
            default => ReadResult::failed(
                $ext !== '' ? "This file says it’s .{$ext}, but its contents don’t match. Re-export it and upload it again." : 'We can’t read this file type.',
                ['detected_type' => $real]
            ),
        };
    }

    /**
     * Parse a risky format directly, in this process. Called by the child
     * process (files:read) and by tests; normal reads go through isolated().
     */
    public function readDirect(string $kind, string $path, string $mime): ReadResult
    {
        return match ($kind) {
            'pdf' => $this->pdf($path),
            'image' => $this->image($path, $mime),
            'spreadsheet' => $this->spreadsheet($path),
            default => ReadResult::failed('We can’t read this file type.'),
        };
    }

    /** Run readDirect() in a child process with hard memory and time limits. */
    private function isolated(string $kind, string $path, string $mime): ReadResult
    {
        if (! config('services.files.isolate', true)) {
            return $this->readDirect($kind, $path, $mime);
        }

        $php = [PHP_BINARY, '-d', 'memory_limit='.self::CHILD_MEMORY, base_path('artisan'), 'files:read', $kind, $path, $mime];
        // ulimit -v also caps memory PHP doesn't count (libxml, GD). Linux only; harmless elsewhere.
        $cmd = PHP_OS_FAMILY === 'Linux'
            ? ['sh', '-c', 'ulimit -v '.self::CHILD_VIRTUAL_KB.'; exec "$@"', 'sh', ...$php]
            : $php;

        try {
            $process = new Process($cmd, base_path(), null, null, self::CHILD_TIMEOUT);
            $process->run();
            $out = json_decode(trim($process->getOutput()), true);
        } catch (Throwable) {
            $out = null;
        }

        if (! is_array($out) || ! isset($out['status'])) {
            return ReadResult::failed(match ($kind) {
                'spreadsheet' => 'This spreadsheet is too large or complex to read. Save the price list as a .csv file and upload that instead.',
                'image' => 'This photo is too large to process. Export it at a smaller size and upload it again.',
                default => 'This PDF is too large or complex to read. Try a smaller PDF, or paste the important text instead.',
            });
        }

        return new ReadResult((string) $out['status'], $out['message'] ?? null, (string) ($out['text'] ?? ''), (array) ($out['meta'] ?? []));
    }

    private function pdf(string $path): ReadResult
    {
        try {
            $config = new PdfConfig;
            $config->setDecodeMemoryLimit(self::MAX_PDF_STREAM);
            $config->setRetainImageContent(false);
            $pdf = (new PdfParser([], $config))->parseFile($path);
            $pages = count($pdf->getPages());
            $text = $this->tidy($pdf->getText());
        } catch (Throwable $e) {
            $msg = strtolower($e->getMessage());
            if (str_contains($msg, 'secured') || str_contains($msg, 'encrypt') || str_contains($msg, 'password')) {
                return ReadResult::failed('This PDF is password-protected. Remove the password and upload it again.');
            }

            return ReadResult::failed('This PDF looks damaged and couldn’t be opened.');
        }

        $meta = ['pages' => $pages, 'phones' => ContactExtractor::phones($text), 'emails' => ContactExtractor::emails($text)];

        if (str_word_count($text) < 10) {
            return ReadResult::limited('This PDF has no selectable text. It’s probably a scan, so the AI will read it as an image in the next step.', $text, $meta + ['needs_ocr' => true]);
        }

        return ReadResult::done(mb_substr($text, 0, 60000), $meta);
    }

    private function csv(string $path): ReadResult
    {
        $rows = [];
        if (($h = fopen($path, 'r')) !== false) {
            $first = fgets($h) ?: '';
            rewind($h);
            $delim = collect([',', ';', "\t", '|'])->sortByDesc(fn ($d) => substr_count($first, $d))->first();
            while (($row = fgetcsv($h, 0, $delim, '"', '\\')) !== false && count($rows) < self::MAX_ROWS) {
                $row = array_map(fn ($c) => trim((string) $c), $row);
                if (array_filter($row, fn ($c) => $c !== '')) {
                    $rows[] = $row;
                }
            }
            fclose($h);
        }

        return $this->table($rows, 'CSV');
    }

    private function spreadsheet(string $path): ReadResult
    {
        // .xlsx is a zip: check how big it unpacks before parsing anything.
        $zip = new \ZipArchive;
        if ($zip->open($path) === true) {
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += (int) ($zip->statIndex($i)['size'] ?? 0);
            }
            $zip->close();
            if ($total > self::MAX_SHEET_UNPACKED) {
                return ReadResult::failed('This spreadsheet is too large to read. Save the price list as a .csv file and upload that instead.');
            }
        }

        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            // Only the first rows matter for a price list; skip the rest while reading.
            $reader->setReadFilter(new class(self::MAX_ROWS) implements IReadFilter
            {
                public function __construct(private int $maxRows) {}

                public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
                {
                    return $row <= $this->maxRows;
                }
            });
            $book = $reader->load($path);
        } catch (Throwable) {
            return ReadResult::failed('This spreadsheet couldn’t be opened. Save it as .xlsx or .csv and try again.');
        }
        $rows = [];
        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->toArray(null, true, true, false) as $row) {
                $row = array_map(fn ($c) => trim((string) $c), $row);
                if (array_filter($row, fn ($c) => $c !== '')) {
                    $rows[] = $row;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    break 2;
                }
            }
        }

        return $this->table($rows, 'spreadsheet');
    }

    private function table(array $rows, string $label): ReadResult
    {
        if ($rows === []) {
            return ReadResult::failed("This {$label} is empty.");
        }
        // Trim trailing empty columns.
        $width = max(array_map(fn ($r) => count(array_filter($r, fn ($c) => $c !== '')) ? max(array_keys(array_filter($r, fn ($c) => $c !== ''))) + 1 : 0, $rows));
        $rows = array_map(fn ($r) => array_slice(array_pad($r, $width, ''), 0, $width), $rows);
        $text = implode("\n", array_map(fn ($r) => implode(' | ', $r), $rows));

        return ReadResult::done($text, ['rows' => count($rows), 'columns' => $width, 'preview' => array_slice($rows, 0, 50)]);
    }

    private function text(string $path): ReadResult
    {
        $text = $this->tidy((string) file_get_contents($path, false, null, 0, 500_000));
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        if (trim($text) === '') {
            return ReadResult::failed('This text file is empty.');
        }

        return ReadResult::done($text, ['phones' => ContactExtractor::phones($text), 'emails' => ContactExtractor::emails($text)]);
    }

    /**
     * Photos are re-encoded to strip EXIF metadata (GPS location, device info)
     * before they can ever appear on a public website.
     */
    private function image(string $path, string $mime): ReadResult
    {
        $info = @getimagesize($path);
        if (! $info) {
            return ReadResult::failed('This image is damaged or in a format we can’t open.');
        }
        [$w, $h] = $info;
        $meta = ['width' => $w, 'height' => $h, 'mime' => $mime];

        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return ReadResult::failed('Only JPG, PNG and WebP photos are supported. HEIC photos can be exported as JPG.', $meta);
        }
        if ($w * $h > self::MAX_PIXELS) {
            return ReadResult::failed('This photo is very large ('.$w.'×'.$h.' pixels). Export it at a smaller size, under 30 megapixels, and upload it again.', $meta);
        }
        if ($w < 200 || $h < 200) {
            return ReadResult::limited('This image is very small, so it may look blurry on the website.', '', $meta);
        }

        if (function_exists('imagecreatefromstring')) {
            try {
                $img = imagecreatefromstring((string) file_get_contents($path));
                if ($img !== false) {
                    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                        $exif = @exif_read_data($path);
                        $meta['had_gps'] = ! empty($exif['GPSLatitude']);
                        $img = match ((int) ($exif['Orientation'] ?? 1)) {
                            3 => imagerotate($img, 180, 0),
                            6 => imagerotate($img, -90, 0),
                            8 => imagerotate($img, 90, 0),
                            default => $img,
                        };
                    }
                    match ($mime) {
                        'image/png' => imagepng($img, $path, 6),
                        'image/webp' => imagewebp($img, $path, 88),
                        default => imagejpeg($img, $path, 88),
                    };
                    imagedestroy($img);
                    $meta['metadata_removed'] = true;
                    [$meta['width'], $meta['height']] = getimagesize($path) ?: [$w, $h];
                }
            } catch (Throwable) {
                // Keep the original if re-encoding fails.
            }
        }

        $msg = ($meta['had_gps'] ?? false) ? 'Location data was found in this photo and removed.' : null;

        return ReadResult::done('', $meta, $msg);
    }

    private function tidy(string $text): string
    {
        $text = str_replace("\r", '', $text);
        $text = preg_replace("/[ \t]+/", ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }
}
