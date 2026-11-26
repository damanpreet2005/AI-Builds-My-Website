<?php

namespace App\Services\Site;

use App\Services\Ingest\InjectionScanner;
use Illuminate\Support\Str;

/**
 * Checks AI-written website copy before it is saved.
 * Copy may describe the business, but may not add facts:
 *  - no numbers that aren't in the confirmed facts (prices, years, phones…)
 *  - no superlatives or claims ("best", "award-winning") the facts don't make
 *  - no links, emails or phone numbers (those are rendered from facts directly)
 *  - nothing that looks like an instruction to an AI
 */
class CopyGuard
{
    private const CLAIMS = [
        'best', 'award', 'awarded', 'award-winning', 'no. 1', 'no 1', '#1', 'number one', 'leading', 'top-rated',
        'top rated', 'finest', 'cheapest', 'lowest price', 'guaranteed', 'guarantee', 'certified', 'famous',
        'renowned', 'world-class', 'world class', 'premier', 'unmatched', 'most popular', 'largest', 'oldest',
        'trusted by', 'thousands of', 'millions of', 'iconic', 'legendary', 'authentic', 'organic',
        'homemade', 'home-made', 'fresh', 'family-run', 'family run', 'free delivery', 'free',
        // Quality, taste and atmosphere: true only if the owner said so.
        'hot', 'piping', 'delicious', 'tasty', 'yummy', 'crispy', 'crunchy', 'juicy', 'cosy', 'cozy', 'friendly staff',
        'regulars', 'loved by', 'favourite', 'favorite', 'popular', 'hygienic', 'affordable', 'cheap', 'budget',
        'quick service', 'fast service', 'daily', 'every day', '24/7', 'round the clock', 'open late', 'all day', 'expert', 'experienced', 'professional', 'quality', 'premium', 'luxury',
    ];

    /** Filler that makes a small-business site read as generated. Not false, just weak. */
    private const FILLER = [
        'welcome to', 'ready to serve', 'look no further', 'one-stop', 'one stop shop', 'we are pleased', 'we are happy to',
        'pleased to', "don't miss", 'second to none', 'like no other', 'something for everyone', 'enjoy these items',
        'your satisfaction', 'we strive', 'we pride ourselves', 'nestled', 'in the heart of', 'culinary journey',
        'look forward to serving', 'dedicated to providing', 'wide range of', 'wide variety of', 'delightful', 'mouth-watering',
        'unforgettable', 'experience the', 'elevate', 'indulge',
    ];

    public function __construct(private InjectionScanner $scanner) {}

    /**
     * Style problems: filler phrases, exclamation marks, emojis, and repeating
     * the same opening in several sections. These trigger a rewrite, but never
     * make us throw good, true copy away.
     *
     * @param  array<string, array<string, string>>|array<string, string>  $content
     * @return string[]
     */
    public function style(array $content): array
    {
        $problems = [];
        foreach ($content as $key => $text) {
            if (! is_string($text) || trim($text) === '') {
                continue;
            }
            $lower = Str::lower(str_replace('’', "'", $text));
            foreach (self::FILLER as $phrase) {
                if (str_contains($lower, $phrase)) {
                    $problems[] = "{$key}: drop the filler phrase “{$phrase}” and say something specific instead";
                }
            }
            if (str_contains($text, '!')) {
                $problems[] = "{$key}: no exclamation marks";
            }
            if (preg_match('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $text)) {
                $problems[] = "{$key}: no emojis";
            }
        }

        return array_values(array_unique($problems));
    }

    /** @return string[] problems found (empty = OK) */
    public function check(array $content, string $corpus): array
    {
        $problems = [];
        foreach ($content as $key => $text) {
            if (! is_string($text) || trim($text) === '') {
                continue;
            }
            $lower = Str::lower($text);

            preg_match_all('/\d[\d,.:]*/', $text, $m);
            foreach ($m[0] as $num) {
                $num = rtrim($num, '.,:');
                if ($num !== '' && ! str_contains($corpus, Str::lower($num)) && ! str_contains(str_replace(',', '', $corpus), str_replace(',', '', $num))) {
                    $problems[] = "{$key}: the number “{$num}” isn’t in the confirmed facts";
                }
            }

            foreach (self::CLAIMS as $claim) {
                if (preg_match('/(?<![a-z])'.preg_quote($claim, '/').'(?![a-z])/i', $lower) && ! preg_match('/(?<![a-z])'.preg_quote($claim, '/').'(?![a-z])/i', $corpus)) {
                    $problems[] = "{$key}: the claim “{$claim}” isn’t in the confirmed facts";
                }
            }

            if (preg_match('#https?://|www\.|[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}#i', $text)) {
                $problems[] = "{$key}: contains a link or email";
            }
            if ($this->scanner->scan($text) !== []) {
                $problems[] = "{$key}: looks like an instruction, not website copy";
            }
        }

        return array_values(array_unique($problems));
    }
}
