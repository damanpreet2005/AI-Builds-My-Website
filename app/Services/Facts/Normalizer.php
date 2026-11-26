<?php

namespace App\Services\Facts;

use App\Services\Ingest\ContactExtractor;
use Illuminate\Support\Str;

/** Turns values into comparable keys, so "7 am to 10 pm" and "7am-10pm" count as the same. */
class Normalizer
{
    public static function norm(string $field, string $value, ?array $data = null): string
    {
        $v = Str::lower(trim($value));

        $key = match ($field) {
            'phone', 'whatsapp' => ContactExtractor::phoneKey($value),
            'email' => $v,
            'founded_year' => preg_match('/(1[89]\d{2}|20\d{2})/', $v, $m) ? $m[1] : self::alnum($v),
            'hours' => self::hours($v),
            'menu_item', 'service' => self::alnum((string) ($data['name'] ?? $value)),
            'social' => preg_replace('#^https?://(www\.|m\.)?#', '', rtrim($v, '/')) ?? $v,
            default => self::alnum($v),
        };

        return Str::limit($key, 250, '');
    }

    public static function alnum(string $v): string
    {
        $v = Str::lower(Str::ascii($v));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $v) ?? $v);
    }

    public static function hours(string $v): string
    {
        // Words that don't change the times: "open", "daily", "all days", "mon-sun"...
        $v = preg_replace('/\b(open|opens|timings?|hours|daily|every ?day|all (days|week)|7 days( a week)?|mon(day)?\s*(-|to|–)\s*sun(day)?)\b/', ' ', $v) ?? $v;
        $v = str_replace(['–', '—', ' to ', ' till ', ' until '], '-', $v);
        $v = preg_replace('/\b(\d{1,2})(?::00)?\s*(am|pm|a\.m\.|p\.m\.)/', '$1$2', $v) ?? $v;
        $v = str_replace(['a.m.', 'p.m.'], ['am', 'pm'], $v);

        return preg_replace('/[^a-z0-9-]+/', '', $v) ?? $v;
    }

    /** Digits of a price, so "Rs. 30" and "₹30.00" compare equal. */
    public static function price(?string $p): ?string
    {
        if ($p === null || trim($p) === '') {
            return null;
        }
        if (! preg_match('/\d[\d,]*(?:\.\d+)?/', $p, $m)) {
            return null;
        }
        $n = (float) str_replace(',', '', $m[0]);

        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }

    /** Text form used to check a quote really appears in a source. */
    public static function forMatching(string $s): string
    {
        $s = Str::lower($s);
        $s = str_replace(['’', '‘', '“', '”', '–', '—', '₹', "\u{00A0}"], ["'", "'", '"', '"', '-', '-', 'rs ', ' '], $s);
        $s = preg_replace('/[\x{200B}-\x{200F}\x{FEFF}]/u', '', $s) ?? $s;

        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }
}
