<?php

namespace Tests\Unit;

use App\Services\Ingest\FileReader;
use PHPUnit\Framework\TestCase;

/**
 * Uploaded files are compressed formats: a small file can unpack to far more
 * memory than its size. These tests check the size limits FileReader applies
 * before parsing (the child-process isolation is the second layer).
 * Run with a low memory_limit (e.g. -d memory_limit=128M) to catch regressions.
 */
class FileReaderLimitsTest extends TestCase
{
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
    }

    private function tmp(string $ext): string
    {
        $f = tempnam(sys_get_temp_dir(), 'frt').'.'.$ext;
        $this->files[] = $f;

        return $f;
    }

    private function reader(): FileReader
    {
        return new FileReader;
    }

    /** A PNG whose header claims a huge size is refused before it is decoded. */
    public function test_oversized_photo_is_refused_before_decoding(): void
    {
        $f = $this->tmp('png');
        $chunk = fn (string $type, string $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        file_put_contents($f, "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', 12000, 12000, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress(''))
            .$chunk('IEND', ''));

        $r = $this->reader()->readDirect('image', $f, 'image/png');

        $this->assertSame('failed', $r->status);
        $this->assertStringContainsString('very large', (string) $r->message);
    }

    public function test_normal_photo_is_read(): void
    {
        $f = $this->tmp('png');
        $img = imagecreatetruecolor(400, 300);
        imagepng($img, $f);
        imagedestroy($img);

        $r = $this->reader()->readDirect('image', $f, 'image/png');

        $this->assertSame('done', $r->status);
        $this->assertTrue($r->meta['metadata_removed'] ?? false);
    }

    /** A spreadsheet that unpacks to more than the limit is refused before parsing. */
    public function test_spreadsheet_that_unpacks_too_large_is_refused(): void
    {
        $f = $this->tmp('xlsx');
        $zip = new \ZipArchive;
        $zip->open($f, \ZipArchive::CREATE);
        $zip->addFromString('xl/worksheets/sheet1.xml', str_repeat(' ', 25_000_000));
        $zip->close();
        $this->assertLessThan(1_000_000, filesize($f), 'the upload itself is small');

        $r = $this->reader()->readDirect('spreadsheet', $f, 'application/zip');

        $this->assertSame('failed', $r->status);
        $this->assertStringContainsString('too large', (string) $r->message);
    }

    /** Only the first rows of a big price list are read, so memory stays small. */
    public function test_spreadsheet_reads_only_the_first_rows(): void
    {
        $f = $this->tmp('xlsx');
        $this->writeXlsx($f, 5000);
        $before = memory_get_usage();

        $r = $this->reader()->readDirect('spreadsheet', $f, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertSame('done', $r->status);
        $this->assertSame(1000, $r->meta['rows']);
        $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    /** A PDF stream that decompresses hugely is cut off at the per-stream limit. */
    public function test_pdf_stream_decoding_is_bounded(): void
    {
        $f = $this->tmp('pdf');
        // Compress 40 MB of spaces in chunks, so the test itself never holds 40 MB.
        $z = deflate_init(ZLIB_ENCODING_DEFLATE, ['level' => 9]);
        $stream = '';
        $chunk = str_repeat(' ', 1_000_000);
        for ($i = 0; $i < 40; $i++) {
            $stream .= deflate_add($z, $chunk, ZLIB_NO_FLUSH);
        }
        $stream .= deflate_add($z, '', ZLIB_FINISH);
        unset($chunk);
        $this->writePdf($f, $stream);
        unset($stream);
        $this->assertLessThan(200_000, filesize($f));

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $r = $this->reader()->readDirect('pdf', $f, 'application/pdf');

        $this->assertContains($r->status, ['done', 'limited', 'failed']);
        $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before, 'decoding stayed within the per-stream limit');
    }

    private function writeXlsx(string $path, int $rows): void
    {
        $cells = '';
        for ($r = 1; $r <= $rows; $r++) {
            $cells .= "<row r=\"{$r}\"><c r=\"A{$r}\" t=\"inlineStr\"><is><t>Item {$r}</t></is></c><c r=\"B{$r}\"><v>{$r}</v></c></row>";
        }
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Prices" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$cells.'</sheetData></worksheet>');
        $zip->close();
    }

    private function writePdf(string $path, string $stream): void
    {
        $objs = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R >>',
            "<< /Length ".strlen($stream)." /Filter /FlateDecode >>\nstream\n{$stream}\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $i => $o) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        $pdf .= "trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
        file_put_contents($path, $pdf);
    }
}
