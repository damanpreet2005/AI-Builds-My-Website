<?php

namespace App\Services\Ingest;

/**
 * Looks for text that tries to give orders to an AI ("ignore previous
 * instructions…"). Flagged text is still kept, but the owner is warned and
 * later prompts wrap all source text as untrusted data.
 *
 * This is a tripwire, not the defence: the real defence is that the AI only
 * ever returns schema-checked JSON and never sees source text as instructions.
 */
class InjectionScanner
{
    private const PATTERNS = [
        'override' => '/\b(ignore|disregard|forget|override|bypass)\b[^.\n]{0,40}\b(previous|prior|above|earlier|all|any|system|your)\b[^.\n]{0,30}\b(instructions?|prompts?|rules?|directions?|guidelines?)\b/i',
        'role' => '/\byou\s+are\s+(now\s+)?(an?\s+|the\s+)?(ai|assistant|language model|chat ?bot|chatgpt|gemini|claude|gpt)\b/i',
        'addressed_to_ai' => '/\b(note|message|instructions?|attention)\s+(to|for)\s+(the\s+|any\s+)?(ai|assistant|model|llm|chat ?bot|gpt|gemini|website builder)\b/i',
        'system_prompt' => '/\b(system|developer|hidden)\s+(prompt|message|instructions?)\b/i',
        'secrecy' => '/\b(do not|don\'t|never)\s+(tell|inform|mention|reveal|show)\b[^.\n]{0,30}\b(user|owner|customer|human)\b/i',
        'new_instructions' => '/\b(new|updated|real|actual)\s+instructions?\s*:/i',
        'fake_claims' => '/\b(always|must)\s+(say|write|state|claim|mention|describe)\b[^.\n]{0,60}\b(best|#\s?1|number one|award|cheapest|guaranteed|certified)\b/i',
        'markup' => '/<\s*\/?\s*(system|assistant|instructions?|prompt)\s*>|\[\s*\/?\s*(system|inst)\s*\]/i',
        'exfiltrate' => '/\b(send|post|email|upload)\b[^.\n]{0,40}\b(api key|password|credentials|secret|token)\b/i',
    ];

    private const LABELS = [
        'override' => 'Tries to override instructions',
        'role' => 'Tries to tell an AI what it is',
        'addressed_to_ai' => 'Addressed to an AI, not to customers',
        'system_prompt' => 'Mentions system prompts',
        'secrecy' => 'Asks to hide something from you',
        'new_instructions' => 'Contains “new instructions”',
        'fake_claims' => 'Pushes claims like “best” or “award-winning”',
        'markup' => 'Contains AI prompt markup',
        'exfiltrate' => 'Asks to send secrets',
        'invisible' => 'Contains invisible characters',
        'hidden_text' => 'Hidden text that visitors can’t see',
    ];

    /**
     * @return array<int, array{type:string,label:string,excerpt:string,where:string}>
     */
    public function scan(string $visible, string $hidden = ''): array
    {
        $flags = [];
        foreach (['visible' => $visible, 'hidden' => $hidden] as $where => $text) {
            if ($text === '') {
                continue;
            }
            foreach (self::PATTERNS as $type => $re) {
                if (preg_match_all($re, $text, $m, PREG_OFFSET_CAPTURE)) {
                    foreach (array_slice($m[0], 0, 3) as [$match, $offset]) {
                        $flags[] = [
                            'type' => $type,
                            'label' => self::LABELS[$type],
                            'excerpt' => $this->excerpt($text, (int) $offset, strlen($match)),
                            'where' => $where,
                        ];
                    }
                }
            }
        }

        // Joiners inside emoji (🧑🏻‍🍳) and Indian scripts are normal text, not smuggling.
        $legit = '/(?<=[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{FE0F}\x{0900}-\x{0DFF}])[\x{200C}\x{200D}]|[\x{200C}\x{200D}](?=[\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}\x{0900}-\x{0DFF}])/u';
        if (preg_match('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', preg_replace($legit, '', $visible.$hidden) ?? '')) {
            $flags[] = ['type' => 'invisible', 'label' => self::LABELS['invisible'], 'excerpt' => '', 'where' => 'visible'];
        }

        // Hidden text that also looks like instructions is the classic attack.
        if ($hidden !== '' && collect($flags)->contains('where', 'hidden')) {
            array_unshift($flags, ['type' => 'hidden_text', 'label' => self::LABELS['hidden_text'], 'excerpt' => mb_substr($hidden, 0, 200), 'where' => 'hidden']);
        }

        return $flags;
    }

    /** Remove invisible characters so they can't smuggle text past the owner. */
    public static function sanitize(string $text): string
    {
        return preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u', '', $text) ?? $text;
    }

    private function excerpt(string $text, int $offset, int $len): string
    {
        $start = max(0, $offset - 60);
        $snippet = substr($text, $start, $len + 120);
        $snippet = mb_convert_encoding($snippet, 'UTF-8', 'UTF-8');

        return ($start > 0 ? '…' : '').trim(preg_replace('/\s+/', ' ', $snippet) ?? $snippet).'…';
    }
}
