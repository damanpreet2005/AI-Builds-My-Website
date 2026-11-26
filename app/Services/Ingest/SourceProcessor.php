<?php

namespace App\Services\Ingest;

use App\Models\Source;
use Throwable;

/** Reads one source of any kind and saves the result. Never throws. */
class SourceProcessor
{
    public function __construct(
        private LinkFetcher $links,
        private FileReader $files,
        private InjectionScanner $scanner,
    ) {}

    public function process(Source $source): Source
    {
        $source->update(['status' => 'processing', 'status_message' => null]);

        try {
            $result = match ($source->origin) {
                'file' => $this->files->read($source),
                'link', 'search' => $this->links->fetch($source->url, $source->kind),
                'owner' => $this->ownerText($source),
                default => ReadResult::failed('Unknown source type.'),
            };
        } catch (Throwable $e) {
            report($e);
            $result = ReadResult::failed('Something went wrong while reading this. Try again.');
        }

        $flags = $this->scanner->scan($result->text, $result->hiddenText);
        $text = InjectionScanner::sanitize($result->text);

        $source->update([
            'status' => $result->status,
            'status_message' => $result->message,
            'content' => $text !== '' ? $text : $source->content,
            'word_count' => str_word_count($text),
            'meta' => array_merge($source->meta ?? [], $result->meta),
            'flags' => $flags ?: null,
        ]);

        return $source;
    }

    private function ownerText(Source $source): ReadResult
    {
        $text = trim((string) $source->content);
        if ($text === '') {
            return ReadResult::failed('Nothing was entered.');
        }

        return ReadResult::done($text, [
            'phones' => ContactExtractor::phones($text),
            'emails' => ContactExtractor::emails($text),
        ]);
    }
}
