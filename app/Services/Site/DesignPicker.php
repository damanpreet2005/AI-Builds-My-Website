<?php

namespace App\Services\Site;

use App\Models\Site;

/**
 * Chooses a design from our own themes based on the facts. No AI needed,
 * and the owner can change any of it in the editor.
 */
class DesignPicker
{
    private const RULES = [
        'warm' => '/restaurant|cafe|café|bakery|sweet|food|dhaba|kitchen|tea|chai|coffee|catering|mithai|namkeen|snack|dessert|pizza|biryani|juice|ice ?cream|confection/i',
        'clean' => '/clinic|hospital|doctor|dental|dentist|health|pharma|medical|physio|diagnostic|lab|ca firm|accountant|consult|lawyer|advocate|school|tuition|coaching|academy|education|software|it services/i',
        'bold' => '/gym|fitness|yoga|salon|spa|beauty|parlou?r|barber|tattoo|studio|dance|boutique|fashion|makeup|nail/i',
    ];

    public function pick(array $facts): array
    {
        $text = implode(' ', array_filter([$facts['category'], $facts['name'], implode(' ', $facts['descriptions'])]));

        $theme = 'classic';
        foreach (self::RULES as $t => $re) {
            if (preg_match($re, $text)) {
                $theme = $t;
                break;
            }
        }

        $good = array_values(array_filter($facts['photos'], fn ($p) => $p['quality'] !== 'poor'));
        $hasHeroPhoto = collect($good)->contains(fn ($p) => in_array($p['category'], ['storefront', 'interior', 'food', 'product', 'work_sample'], true));
        $heroStyle = match (true) {
            $hasHeroPhoto && $theme !== 'clean' => 'photo',
            count($good) > 0 => 'split',
            default => 'text',
        };

        return ['theme' => $theme, 'hero_style' => $heroStyle, 'order' => $this->order($theme)];
    }

    /** @return string[] section types in display order */
    public function order(string $theme): array
    {
        return match ($theme) {
            'warm' => ['hero', 'about', 'menu', 'highlights', 'gallery', 'hours', 'services', 'contact'],
            'clean' => ['hero', 'services', 'about', 'highlights', 'hours', 'menu', 'gallery', 'contact'],
            'bold' => ['hero', 'services', 'gallery', 'menu', 'about', 'highlights', 'hours', 'contact'],
            default => ['hero', 'about', 'services', 'menu', 'highlights', 'gallery', 'hours', 'contact'],
        };
    }

    /** Whether a section has anything real to show. Empty sections stay hidden. */
    public static function hasContent(string $type, array $f): bool
    {
        return match ($type) {
            'hero', 'about' => true,
            'menu' => $f['items'] !== [],
            'services' => $f['services'] !== [],
            'highlights' => $f['highlights'] !== [] || $f['payment_methods'] !== [] || $f['areas'] !== [],
            'gallery' => count($f['photos']) >= 2,
            'hours' => (bool) $f['hours'],
            'contact' => $f['phones'] || $f['emails'] || $f['address'] || $f['whatsapp'],
            default => false,
        };
    }

    public static function isValid(string $theme, string $hero): bool
    {
        return in_array($theme, Site::THEMES, true) && in_array($hero, Site::HERO_STYLES, true);
    }
}
