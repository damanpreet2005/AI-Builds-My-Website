<?php

namespace App\Services\Facts;

use App\Services\Ingest\InjectionScanner;

/**
 * The anti-hallucination gate. A fact from the AI survives only if:
 *  1. its quote really appears in the cited source (exact, or near-exact), and
 *  2. the value itself is supported by that quote (digits of a phone, a price, a year…), and
 *  3. the quote isn't part of text that tries to instruct an AI.
 */
class Verifier
{
    public function __construct(private InjectionScanner $scanner) {}

    /** @return array{ok:bool, reason:?string, data:?array} */
    public function check(array $fact, string $sourceText): array
    {
        $quote = trim((string) ($fact['quote'] ?? ''));
        $value = trim((string) ($fact['value'] ?? ''));
        $field = (string) ($fact['field'] ?? '');
        $data = $fact['data'] ?? null;

        if ($quote === '' || $value === '') {
            return ['ok' => false, 'reason' => 'no_quote', 'data' => null];
        }

        if (! $this->quoteInSource($quote, $sourceText)) {
            return ['ok' => false, 'reason' => 'quote_not_found', 'data' => null];
        }

        if ($this->scanner->scan($quote) !== []) {
            return ['ok' => false, 'reason' => 'injected', 'data' => null];
        }

        $q = Normalizer::forMatching($quote);
        $digits = fn (string $s) => preg_replace('/\D/', '', $s) ?? '';

        switch ($field) {
            case 'phone':
            case 'whatsapp':
                $d = substr($digits($value), -8);
                if (strlen($d) < 8 || ! str_contains($digits($quote), $d)) {
                    return ['ok' => false, 'reason' => 'value_not_in_quote', 'data' => null];
                }
                break;
            case 'email':
                if (! str_contains($q, strtolower($value))) {
                    return ['ok' => false, 'reason' => 'value_not_in_quote', 'data' => null];
                }
                break;
            case 'founded_year':
                if (! preg_match('/(1[89]\d{2}|20\d{2})/', $value, $m) || ! str_contains($quote, $m[1])) {
                    return ['ok' => false, 'reason' => 'value_not_in_quote', 'data' => null];
                }
                break;
            case 'menu_item':
            case 'service':
                $name = (string) ($data['name'] ?? $value);
                if (! $this->mostWordsIn($name, $q, 0.7)) {
                    return ['ok' => false, 'reason' => 'value_not_in_quote', 'data' => null];
                }
                // A price the quote doesn't contain is dropped, the item is kept.
                $price = Normalizer::price($data['price'] ?? null);
                if ($price !== null && ! str_contains(str_replace(',', '', $quote), explode('.', $price)[0])) {
                    $data['price'] = null;
                    $data['price_dropped'] = true;
                }
                break;
            case 'description':
            case 'highlight':
                // Free text must stay close to the source's own words.
                if (! $this->mostWordsIn($value, $q, 0.6)) {
                    return ['ok' => false, 'reason' => 'value_not_in_quote', 'data' => null];
                }
                break;
        }

        return ['ok' => true, 'reason' => null, 'data' => $data];
    }

    public function quoteInSource(string $quote, string $source): bool
    {
        $q = Normalizer::forMatching($quote);
        $s = Normalizer::forMatching($source);
        if ($q === '' || $s === '') {
            return false;
        }
        if (str_contains($s, $q)) {
            return true;
        }
        // Tolerate small differences (line breaks inside PDFs, dropped punctuation): 90% of the words, in order.
        $qw = preg_split('/[^a-z0-9@.+]+/', $q, -1, PREG_SPLIT_NO_EMPTY);
        if (count($qw) < 3 || count($qw) > 60) {
            return false;
        }
        $sAlnum = ' '.preg_replace('/[^a-z0-9@.+]+/', ' ', $s).' ';
        $pos = 0;
        $found = 0;
        foreach ($qw as $w) {
            $at = strpos($sAlnum, ' '.$w.' ', $pos);
            if ($at !== false) {
                $found++;
                $pos = $at + 1;
            }
        }

        return $found / count($qw) >= 0.9;
    }

    private function mostWordsIn(string $text, string $haystack, float $min): bool
    {
        $words = array_filter(preg_split('/[^a-z0-9]+/', Normalizer::forMatching($text)) ?: [], fn ($w) => strlen($w) > 1);
        if ($words === []) {
            return false;
        }
        $hay = ' '.preg_replace('/[^a-z0-9]+/', ' ', $haystack).' ';
        $hit = count(array_filter($words, fn ($w) => str_contains($hay, ' '.$w.' ')));

        return $hit / count($words) >= $min;
    }
}
