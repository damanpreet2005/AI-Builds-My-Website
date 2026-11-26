<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Used by FileReader: parses one uploaded PDF, spreadsheet or image in a
 * separate process with its own memory and time limits, and prints the
 * result as JSON. Only files inside the app's private storage are accepted.
 */
Artisan::command('files:read {kind} {path} {mime}', function (string $kind, string $path, string $mime) {
    $root = realpath(storage_path('app'));
    $real = realpath($path);
    if (! $root || ! $real || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR) || ! is_file($real)) {
        $this->line(json_encode(['status' => 'failed', 'message' => 'The uploaded file is missing. Upload it again.']));

        return 1;
    }
    $result = app(\App\Services\Ingest\FileReader::class)->readDirect($kind, $real, $mime);
    $this->line(json_encode([
        'status' => $result->status, 'message' => $result->message, 'text' => $result->text, 'meta' => $result->meta,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

    return 0;
})->purpose('Parse one uploaded file in isolation (used internally)');
