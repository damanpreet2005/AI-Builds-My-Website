<?php

namespace App\Services\Ingest;

class LinkClassifier
{
    public static function kind(string $url): string
    {
        $host = strtolower(preg_replace('/^(www\.|m\.|mobile\.|web\.)/', '', parse_url($url, PHP_URL_HOST) ?? ''));
        $path = strtolower(parse_url($url, PHP_URL_PATH) ?? '');

        return match (true) {
            $host === 'instagram.com' || $host === 'instagr.am' => 'instagram',
            in_array($host, ['facebook.com', 'fb.com', 'fb.me', 'business.facebook.com'], true) => 'facebook',
            $host === 'maps.app.goo.gl', $host === 'g.page', $host === 'g.co',
            $host === 'business.google.com', str_starts_with($host, 'maps.google.'),
            ($host === 'goo.gl' && str_starts_with($path, '/maps')),
            (preg_match('/^google\.[a-z.]+$/', $host) && str_starts_with($path, '/maps')),
            (preg_match('/^google\.[a-z.]+$/', $host) && str_starts_with($path, '/search')) => 'google_business',
            in_array($host, ['x.com', 'twitter.com', 'linkedin.com', 'youtube.com', 'youtu.be', 'threads.net', 'pinterest.com', 'wa.me', 'api.whatsapp.com'], true) => 'social',
            default => 'website',
        };
    }
}
