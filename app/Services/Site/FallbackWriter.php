<?php

namespace App\Services\Site;

/**
 * Plain, factual copy built only from the confirmed facts.
 * Used when the AI is down, or when its text fails the CopyGuard twice.
 */
class FallbackWriter
{
    public function write(string $type, array $f): array
    {
        $food = (bool) preg_match('/restaurant|cafe|café|bakery|sweet|food|tea|chai|coffee|snack|kitchen|dhaba|namkeen/i', (string) $f['category'].' '.$f['name']);
        $where = $f['city'];
        $what = $f['category'] ? lcfirst($f['category']) : null;

        return match ($type) {
            'hero' => [
                'headline' => $f['name'],
                'subheadline' => $what ? ucfirst($what).' in '.$where.'.' : 'In '.$where.'.',
            ],
            'about' => [
                'heading' => 'About us',
                'text' => $f['descriptions']
                    ? implode(' ', array_map(fn ($d) => rtrim($d, '.').'.', array_slice($f['descriptions'], 0, 3)))
                    : trim($f['name'].($what ? ' is a '.$what : ' is a business').' in '.$where.'.'
                        .($f['founded_year'] ? ' Serving customers since '.$f['founded_year'].'.' : '')),
            ],
            'menu' => ['heading' => $food ? 'Menu' : 'Products and prices', 'intro' => ''],
            'services' => ['heading' => 'Services', 'intro' => ''],
            'highlights' => ['heading' => 'Good to know'],
            'gallery' => ['heading' => 'Gallery'],
            'hours' => ['heading' => 'Opening hours'],
            'contact' => [
                'heading' => $f['address'] ? 'Visit us' : 'Get in touch',
                'text' => '',
            ],
            default => [],
        };
    }
}
