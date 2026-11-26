<?php

namespace App\Services\Ingest;

/**
 * Outcome of reading one source.
 *
 * status: done     – read fully
 *         limited  – only partial info (e.g. login wall, scanned PDF)
 *         blocked  – the site refused automated access
 *         failed   – could not read at all
 */
class ReadResult
{
    public function __construct(
        public string $status,
        public ?string $message = null,
        public string $text = '',
        public array $meta = [],
        /** Text that was invisible to a human reader (hidden HTML, etc.). Scanned, never used as content. */
        public string $hiddenText = '',
    ) {}

    public static function done(string $text, array $meta = [], ?string $message = null): self
    {
        return new self('done', $message, $text, $meta);
    }

    public static function limited(string $message, string $text = '', array $meta = []): self
    {
        return new self('limited', $message, $text, $meta);
    }

    public static function blocked(string $message, array $meta = []): self
    {
        return new self('blocked', $message, '', $meta);
    }

    public static function failed(string $message, array $meta = []): self
    {
        return new self('failed', $message, '', $meta);
    }
}
