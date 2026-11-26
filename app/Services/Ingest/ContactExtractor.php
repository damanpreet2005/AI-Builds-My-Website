<?php

namespace App\Services\Ingest;

/** Finds phone numbers and emails in plain text. Used later to spot conflicts. */
class ContactExtractor
{
    /** @return string[] normalized phone numbers (digits, optional leading +) */
    public static function phones(string $text): array
    {
        preg_match_all('/(?<![\d])(?:\+?\d{1,3}[\s.-]?)?(?:\(?\d{2,5}\)?[\s.-]?)?\d{3,5}[\s.-]?\d{3,5}(?![\d])/', $text, $m);
        $out = [];
        foreach ($m[0] as $raw) {
            $n = self::normalizePhone($raw);
            if ($n !== null) {
                $out[$n] = true;
            }
        }

        return array_keys($out);
    }

    public static function normalizePhone(string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if (strlen($digits) < 8 || strlen($digits) > 13) {
            return null;
        }
        // Looks like a year range or a price, not a phone.
        if (preg_match('/^(19|20)\d{2}(19|20)\d{2}$/', $digits)) {
            return null;
        }
        // Indian mobile: compare on the last 10 digits.
        if (strlen($digits) >= 10 && preg_match('/^(?:91|0)?([6-9]\d{9})$/', $digits, $mm)) {
            return '+91'.$mm[1];
        }

        return (str_starts_with(trim($raw), '+') ? '+' : '').$digits;
    }

    /** Last 10 digits, for loose matching between sources. */
    public static function phoneKey(string $phone): string
    {
        $d = preg_replace('/\D/', '', $phone) ?? '';

        return substr($d, -10);
    }

    /** @return string[] */
    public static function emails(string $text): array
    {
        preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $m);

        return array_values(array_unique(array_map('strtolower', $m[0])));
    }
}
