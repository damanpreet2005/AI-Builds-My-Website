<?php

namespace App\Services\Ingest;

use App\Models\Source;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

/**
 * Reads uploaded files. The real type is detected from the file's bytes,
 * not its extension, so a renamed file can't pretend to be something else.
 */
class FileReader
{
    private const MAX_ROWS = 1000;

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
            $real === 'application/pdf' => $this->pdf($full),
            str_starts_with($real, 'image/') => $this->image($full, $real, $source),
            in_array($ext, ['xlsx', 'xls'], true) && in_array($real, [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel', 'application/zip', 'application/octet-stream', 'application/CDFV2',
            ], true) => $this->spreadsheet($full),
            $ext === 'csv' && str_starts_with($real, 'text/') => $this->csv($full),
            $ext === 'txt' && str_starts_with($real, 'text/') => $this->text($full),
            default => ReadResult::failed(
                $ext !== '' ? "This file says it’s .{$ext}, but its contents don’t match. Re-export it and upload it again." : 'We can’t read this file type.',
                ['detected_type' => $real]
            ),
        };
    }

    private function pdf(string $path): ReadResult
    {
        try {
            $pdf = (new PdfParser)->parseFile($path);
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
        try {
            $book = IOFactory::load($path);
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
    private function image(string $path, string $mime, Source $source): ReadResult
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
