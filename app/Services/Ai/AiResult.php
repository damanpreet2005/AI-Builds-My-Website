<?php

namespace App\Services\Ai;

class AiResult
{
    /**
     * @param  array<int, array{title:?string, uri:?string}>  $webSources  pages Google Search grounding used
     * @param  array<int, string>  $searchQueries
     */
    public function __construct(
        public readonly string $text,
        public readonly array $webSources = [],
        public readonly array $searchQueries = [],
    ) {}

    /**
     * Parse JSON from the reply. Tolerates ```json fences and leading prose,
     * because grounded (search) calls cannot use strict JSON mode.
     */
    public function json(): array
    {
        $raw = trim($this->text);
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $raw) ?? $raw;

        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Fall back to the outermost {...} or [...] block.
        foreach ([['{', '}'], ['[', ']']] as [$open, $close]) {
            $start = strpos($raw, $open);
            $end = strrpos($raw, $close);
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($raw, $start, $end - $start + 1), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        throw new AiUnavailableException('AI reply was not valid JSON.', 'bad_response');
    }
}
