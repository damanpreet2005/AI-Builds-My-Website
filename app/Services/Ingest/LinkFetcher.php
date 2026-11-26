<?php

namespace App\Services\Ingest;

use App\Services\Facts\Normalizer;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads a public web page politely and honestly. When a site refuses
 * (login walls, 403/429), we record that and ask the owner instead of
 * trying to get around it.
 */
class LinkFetcher
{
    private const UA = 'Mozilla/5.0 (compatible; AIBuildsMyWebsite/0.1; reads pages a business owner shared)';

    private const MAX_BYTES = 3_000_000;

    public function __construct(private HtmlExtractor $html) {}

    public function fetch(string $url, string $kind): ReadResult
    {
        try {
            UrlGuard::check($url);
        } catch (UnsafeUrlException $e) {
            return ReadResult::failed($e->getMessage());
        }

        try {
            $response = $this->get($url);
        } catch (Throwable $e) {
            $unsafe = $this->findUnsafe($e);
            if ($unsafe) {
                return ReadResult::failed('This link redirected to a private address, so we stopped.');
            }
            if ($kind === 'google_business') {
                return $this->googleBusiness($url, null);
            }

            return ReadResult::failed(str_contains(strtolower($e->getMessage()), 'timed out')
                ? 'The site took too long to respond.'
                : 'We couldn’t connect to this site. Check that the link opens in a browser.');
        }

        $finalUrl = (string) ($response->effectiveUri() ?? $url);

        if ($kind === 'google_business') {
            return $this->googleBusiness($finalUrl, $response);
        }

        $status = $response->status();
        $label = $this->label($kind);

        if (in_array($status, [401, 403, 429, 999], true)) {
            return ReadResult::blocked("{$label} blocked automated reading (HTTP {$status}). Paste the details from this page instead.", ['http_status' => $status, 'final_url' => $finalUrl]);
        }
        if ($status === 404 || $status === 410) {
            return ReadResult::failed("This page doesn’t exist (HTTP {$status}). Check the link.", ['http_status' => $status]);
        }
        if ($status >= 400) {
            return ReadResult::failed("The site returned an error (HTTP {$status}). Try again later.", ['http_status' => $status]);
        }

        $type = strtolower($response->header('Content-Type'));
        if ($type !== '' && ! str_contains($type, 'html') && ! str_contains($type, 'xml')) {
            return ReadResult::failed('This link isn’t a web page. If it’s a file, download it and upload it instead.', ['content_type' => $type]);
        }

        $body = substr($response->body(), 0, self::MAX_BYTES);
        $x = $this->html->extract($body);
        $text = $x['text'];
        $meta = $x['meta'] + ['http_status' => $status, 'final_url' => $finalUrl];
        // The page's own summary (og/meta description) often holds what the visible text cuts off,
        // e.g. an Instagram bio behind "more". Keep it, so facts in it can be quoted and checked.
        $summary = collect([$meta['og']['description'] ?? '', $meta['description'] ?? ''])
            ->map(fn ($d) => trim((string) $d))->sortByDesc(fn ($d) => mb_strlen($d))->first();
        if ($summary !== '' && ! str_contains(Normalizer::forMatching($text), Normalizer::forMatching(mb_substr($summary, 0, 120)))) {
            $text = "Page description: {$summary}\n\n{$text}";
        }
        $meta['phones'] = array_values(array_unique(array_merge($meta['phones_tel'], ContactExtractor::phones($text))));
        $meta['emails'] = array_values(array_unique(array_merge($meta['emails_mailto'], ContactExtractor::emails($text))));
        $words = str_word_count($text);

        $result = ReadResult::done($text, $meta);
        $result->hiddenText = $x['hidden'];

        if (in_array($kind, ['instagram', 'facebook', 'social'], true)) {
            $loginWall = preg_match('#/(accounts/)?login|/checkpoint#i', $finalUrl)
                || ($words < 250 && preg_match('/\b(log ?in|sign ?up|create new account)\b/i', $text));

            if ($loginWall || $words < 40) {
                // Only a real profile description counts. A bare "Instagram" title tells us nothing.
                $description = trim($meta['og']['description'] ?? $meta['description'] ?? '');
                $title = trim($meta['og']['title'] ?? $meta['title'] ?? '');
                $generic = '/^(instagram|facebook|log ?in|sign ?up|welcome|x|twitter|linkedin)\b.{0,40}$|log ?in to (instagram|facebook)|create an account or log ?in|sign up to see|see (instagram )?photos and videos from your (close )?friends/i';
                $summary = trim(($title !== '' && ! preg_match($generic, $title) ? $title."\n" : '').
                    (preg_match($generic, $description) ? '' : $description));

                // A login page's hidden form text ("Password", "Forgotten password?") is not the
                // owner's content, so it isn't scanned for injected instructions.
                if (str_word_count($summary) >= 6) {
                    return ReadResult::limited("{$label} only shows a login page to apps, so we kept the public profile summary. Paste your bio or post captions for more.", $summary, $meta);
                }

                return ReadResult::blocked("{$label} didn’t let us read this profile. Paste your bio, address and hours from it instead.", $meta);
            }
        }

        if ($words < 30 && empty($meta['jsonld'])) {
            $r = ReadResult::limited('This page has almost no readable text. It may need JavaScript to load. Paste the important parts if you can.', $text, $meta);
            $r->hiddenText = $x['hidden'];

            return $r;
        }

        return $result;
    }

    private function get(string $url): Response
    {
        return Http::withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.5',
            'Accept-Language' => 'en-IN,en;q=0.9',
        ])
            ->connectTimeout(6)
            ->timeout(15)
            ->withOptions([
                'allow_redirects' => [
                    'max' => 5,
                    'track_redirects' => true,
                    'on_redirect' => function ($request, $response, $uri) {
                        UrlGuard::check((string) $uri);
                    },
                ],
            ])
            ->get($url);
    }

    /**
     * Google Maps pages are rendered by JavaScript and can’t be read directly.
     * The share link itself still tells us the place name and coordinates.
     */
    private function googleBusiness(string $finalUrl, ?Response $response): ReadResult
    {
        $meta = ['final_url' => $finalUrl];
        $path = urldecode(parse_url($finalUrl, PHP_URL_PATH) ?? '');
        parse_str(parse_url($finalUrl, PHP_URL_QUERY) ?? '', $query);

        if (preg_match('#/maps/place/([^/]+)#', $path, $m)) {
            $meta['place_name'] = trim(str_replace('+', ' ', $m[1]));
        } elseif (! empty($query['q'])) {
            $meta['place_name'] = trim((string) $query['q']);
        }
        if (preg_match('#@(-?\d+\.\d+),(-?\d+\.\d+)#', $finalUrl, $m)) {
            $meta['lat'] = (float) $m[1];
            $meta['lng'] = (float) $m[2];
        } elseif (preg_match('#!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)#', $finalUrl, $m)) {
            $meta['lat'] = (float) $m[1];
            $meta['lng'] = (float) $m[2];
        }

        if ($response && $response->successful()) {
            $x = $this->html->extract(substr($response->body(), 0, self::MAX_BYTES));
            $og = $x['meta']['og'];
            if (! empty($og['title'])) {
                $meta['listing_title'] = $og['title'];
            }
            if (! empty($og['description'])) {
                $meta['listing_description'] = $og['description'];
            }
        }

        $lines = array_filter([
            isset($meta['place_name']) ? 'Place name in link: '.$meta['place_name'] : null,
            $meta['listing_title'] ?? null,
            $meta['listing_description'] ?? null,
            isset($meta['lat']) ? "Map location: {$meta['lat']}, {$meta['lng']}" : null,
        ]);

        if ($lines === []) {
            return ReadResult::limited('Google doesn’t let apps read business listings directly, and this link had no place name in it. We’ll use web search instead.', '', $meta);
        }

        return ReadResult::limited('Google doesn’t let apps read the full listing. We took the name and location from the link, and web search will fill in the rest.', implode("\n", $lines), $meta);
    }

    private function label(string $kind): string
    {
        return match ($kind) {
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'social' => 'This site',
            default => 'This website',
        };
    }

    private function findUnsafe(Throwable $e): ?UnsafeUrlException
    {
        for ($x = $e; $x; $x = $x->getPrevious()) {
            if ($x instanceof UnsafeUrlException) {
                return $x;
            }
        }

        return null;
    }
}
