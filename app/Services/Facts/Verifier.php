<?php

namespace App\Services\Facts;

use App\Services\Ingest\InjectionScanner;

/**
 * The anti-hallucination gate. A fact from the AI survives only if:
 *  1. its quote really appears in the cited source (exact, or near-exact), and
 *  2. the value itself is supported by that quote, for every field: digits of
 *     a phone, a year, the words of an address, the website of a social link…
 *     (a field with no rule of its own still needs its words and numbers in the quote), and
 *  3. neither the quote nor the value is text that tries to instruct an AI.
 */
class Verifier
{
    public function __construct(private InjectionScanner $scanner) {}

    /** @return array{ok:bool, reason:?string, data:?array, value?:string} */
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

        if ($this->scanner->scan($quote) !== [] || $this->scanner->scan($value) !== []) {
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
            case 'social':
                // A web link only (no javascript:, data:…), and its website must be in the quote.
                $url = self::webUrl($value);
                $host = $url ? preg_replace('/^(www\.|m\.)/', '', strtolower((string) parse_url($url, PHP_URL_HOST))) : '';
                if (! $url || $host === '' || ! str_contains(strtolower($quote), $host)) {
                    return ['ok' => false, 'reason' => 'value_not_in_quote', 'data' => null];
                }
                $value = $url;
                break;
            default:
                // Address, hours, category, price range, payment methods, areas and any
                // future field: every number and most words of the value must be in the quote.
                if (! $this->numbersIn($value, $quote) || ! $this->mostWordsIn($value, $q, 0.7)) {
                    return ['ok' => false, 'reason' => 'value_not_in_quote', 'data' => null];
                }
        }

        return ['ok' => true, 'reason' => null, 'data' => $data, 'value' => $value];
    }

    /** "instagram.com/x" -> "https://instagram.com/x"; anything that isn't an http(s) web address -> null. */
    public static function webUrl(string $value): ?string
    {
        $v = trim($value);
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $v)) {
            if (! preg_match('#^[a-z0-9-]+(\.[a-z0-9-]+)+(/\S*)?$#i', $v)) {
                return null;
            }
            $v = 'https://'.$v;
        }
        if (! preg_match('#^https?://#i', $v) || ! filter_var($v, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $v;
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

    /** Every number in the value (a time, a price, a shop number) must also appear in the quote. */
    private function numbersIn(string $value, string $quote): bool
    {
        preg_match_all('/\d+/', $value, $v);
        preg_match_all('/\d+/', str_replace(',', '', $quote), $q);
        $have = array_map(fn ($n) => ltrim($n, '0') ?: '0', $q[0]);
        foreach ($v[0] as $n) {
            if (! in_array(ltrim($n, '0') ?: '0', $have, true)) {
                return false;
            }
        }

        return true;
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
