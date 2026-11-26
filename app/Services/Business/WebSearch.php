<?php

namespace App\Services\Business;

use App\Services\Ingest\HtmlExtractor;
use App\Services\Ingest\LinkClassifier;
use App\Services\Ingest\UrlGuard;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Plain web search that needs no API key (DuckDuckGo's HTML endpoint),
 * plus reading the top result pages. Gives the AI real text to work from,
 * so every candidate business can be checked against what the web says.
 */
class WebSearch
{
    private const ENDPOINT = 'https://html.duckduckgo.com/html/';

    private const UA = 'Mozilla/5.0 (compatible; AIBuildsMyWebsite/0.1; looks up a business its owner named)';

    public function __construct(private HtmlExtractor $html) {}

    /**
     * Search engines block automated traffic now and then, so we try more
     * than one and cache answers (the demo shouldn't hit them repeatedly).
     *
     * @return array<int, array{title:string, url:string, snippet:string}>
     */
    /** Which engine answered the last search, for the owner-facing status line. */
    public ?string $lastEngine = null;

    /**
     * @param  string|null  $mustMention  e.g. the business name: results that never mention it
     *                                    don't count. Engines that block bots sometimes answer
     *                                    with unrelated pages instead of an error.
     */
    public function search(string $query, int $limit = 10, ?string $mustMention = null): array
    {
        $key = 'websearch:'.sha1(mb_strtolower(trim($query)).'|'.$mustMention);
        $cached = Cache::get($key);
        if (is_array($cached) && ($cached['results'] ?? []) !== []) {
            $this->lastEngine = $cached['engine'] ?? null;

            return array_slice($cached['results'], 0, $limit);
        }

        $engines = $this->apiKey() ? ['api', 'duckduckgo', 'bing'] : ['duckduckgo', 'bing'];
        foreach ($engines as $engine) {
            try {
                $results = match ($engine) {
                    'api' => $this->api($query),
                    'duckduckgo' => $this->duckduckgo($query),
                    'bing' => $this->bing($query),
                };
            } catch (Throwable $e) {
                report($e);
                $results = [];
            }
            if ($mustMention !== null) {
                $results = $this->relevant($results, $mustMention);
            }
            if ($results !== []) {
                $this->lastEngine = $engine === 'api' ? ucfirst((string) config('services.search.provider')) : ($engine === 'bing' ? 'Bing' : 'DuckDuckGo');
                Cache::put($key, ['engine' => $this->lastEngine, 'results' => $results], now()->addHours(6));

                return array_slice($results, 0, $limit);
            }
        }
        $this->lastEngine = null;

        return [];
    }

    /** Keep results whose title, snippet or address mention the business name's main word. */
    public function relevant(array $results, string $name): array
    {
        $fold = fn (string $s) => preg_replace('/[^a-z0-9]+/', ' ', strtolower(\Illuminate\Support\Str::ascii(str_replace(['’', "'"], '', $s)))) ?? '';
        $stop = ['the', 'and', 'shop', 'store', 'cafe', 'restaurant', 'hotel', 'centre', 'center', 'clinic', 'india', 'pvt', 'ltd', 'private', 'limited', 'corner', 'house', 'point'];
        $words = array_values(array_filter(explode(' ', $fold($name)), fn ($w) => strlen($w) >= 3 && ! in_array($w, $stop, true)));
        if ($words === []) {
            $words = array_values(array_filter(explode(' ', $fold($name)), fn ($w) => strlen($w) >= 3));
        }
        if ($words === []) {
            return $results;
        }

        return array_values(array_filter($results, function ($r) use ($fold, $words) {
            $hay = ' '.$fold($r['title'].' '.$r['snippet'].' '.$r['url']).' ';
            foreach ($words as $w) {
                if (str_contains($hay, $w)) {
                    return true;
                }
            }

            return false;
        }));
    }

    private function apiKey(): ?string
    {
        $k = config('services.search.key');

        return is_string($k) && trim($k) !== '' ? trim($k) : null;
    }

    /** A real search API: reliable from servers. */
    private function api(string $query): array
    {
        $country = (string) config('services.search.country', 'in');
        if (config('services.search.provider') === 'tavily') {
            $res = Http::withToken($this->apiKey())
                ->connectTimeout(6)->timeout(25)
                ->post('https://api.tavily.com/search', ['query' => $query, 'max_results' => 10, 'search_depth' => 'basic', 'topic' => 'general']);
            $items = $res->successful() ? ($res->json('results') ?? []) : [];
            // The provider's own pages aren't listings of the business.
            $items = array_filter($items, fn ($i) => ! str_contains((string) parse_url((string) ($i['url'] ?? ''), PHP_URL_HOST), 'tavily.com'));

            return array_values(array_filter(array_map(fn ($i) => isset($i['url']) ? $this->row((string) ($i['title'] ?? ''), $i['url'], mb_substr((string) ($i['content'] ?? ''), 0, 1500)) : null, $items)));
        }
        if (config('services.search.provider') === 'brave') {
            $res = Http::withHeaders(['X-Subscription-Token' => $this->apiKey(), 'Accept' => 'application/json'])
                ->connectTimeout(6)->timeout(15)
                ->get('https://api.search.brave.com/res/v1/web/search', ['q' => $query, 'country' => strtoupper($country), 'count' => 10]);
            $items = $res->successful() ? ($res->json('web.results') ?? []) : [];

            return array_values(array_filter(array_map(fn ($i) => isset($i['url']) ? $this->row((string) ($i['title'] ?? ''), $i['url'], strip_tags((string) ($i['description'] ?? ''))) : null, $items)));
        }

        // Serper: Google results, including the local "places" pack.
        $res = Http::withHeaders(['X-API-KEY' => $this->apiKey()])
            ->connectTimeout(6)->timeout(15)
            ->post('https://google.serper.dev/search', ['q' => $query, 'gl' => $country, 'num' => 10]);
        if (! $res->successful()) {
            return [];
        }
        $out = [];
        foreach ($res->json('places') ?? [] as $p) {
            $snippet = implode(' · ', array_filter([$p['address'] ?? null, $p['phoneNumber'] ?? null, $p['category'] ?? null]));
            $url = $p['website'] ?? ('https://www.google.com/maps/search/?api=1&query='.rawurlencode(($p['title'] ?? '').' '.($p['address'] ?? '')));
            $out[$url] = $this->row((string) ($p['title'] ?? ''), $url, $snippet);
        }
        foreach ($res->json('organic') ?? [] as $o) {
            if (isset($o['link']) && ! isset($out[$o['link']])) {
                $out[$o['link']] = $this->row((string) ($o['title'] ?? ''), $o['link'], (string) ($o['snippet'] ?? ''));
            }
        }

        return array_values($out);
    }

    private function duckduckgo(string $query): array
    {
        $res = Http::asForm()->withHeaders(['User-Agent' => self::UA])
            ->connectTimeout(6)->timeout(15)
            ->post(self::ENDPOINT, ['q' => $query, 'kl' => 'in-en']);
        // DuckDuckGo answers 202 with a challenge page when it thinks we're a bot.
        if ($res->status() !== 200 || str_contains($res->body(), 'anomaly')) {
            return [];
        }
        $xp = $this->xpath($res->body());

        $out = [];
        foreach ($xp->query('//a[contains(concat(" ", normalize-space(@class), " "), " result__a ")]') as $a) {
            $url = $this->realUrl($a->getAttribute('href'));
            if (! $url || str_contains($url, 'duckduckgo.com/y.js') || isset($out[$url])) {
                continue; // ads and repeats
            }
            $box = $xp->query('ancestor::div[contains(concat(" ", normalize-space(@class), " "), " result ")][1]', $a)->item(0);
            $snip = $box ? $xp->query('.//*[contains(@class,"result__snippet")]', $box)->item(0) : null;
            $out[$url] = $this->row($a->textContent, $url, $snip?->textContent ?? '');
        }

        return array_values($out);
    }

    private function bing(string $query): array
    {
        $res = Http::withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'en-IN,en;q=0.9'])
            ->connectTimeout(6)->timeout(15)
            ->get('https://www.bing.com/search', ['q' => $query, 'setlang' => 'en-IN', 'cc' => 'IN']);
        if (! $res->successful()) {
            return [];
        }
        $xp = $this->xpath($res->body());

        $out = [];
        foreach ($xp->query('//li[contains(concat(" ", normalize-space(@class), " "), " b_algo ")]') as $li) {
            $a = $xp->query('.//h2//a', $li)->item(0);
            if (! $a) {
                continue;
            }
            $url = $this->realUrl($a->getAttribute('href'));
            if (! $url || isset($out[$url])) {
                continue;
            }
            $snip = $xp->query('.//*[contains(@class,"b_caption")]//p | .//p[contains(@class,"b_lineclamp")]', $li)->item(0);
            $out[$url] = $this->row($a->textContent, $url, $snip?->textContent ?? '');
        }

        return array_values($out);
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();

        return new DOMXPath($doc);
    }

    private function row(string $title, string $url, string $snippet): array
    {
        $clean = fn ($t) => trim(preg_replace('/\s+/u', ' ', html_entity_decode($t, ENT_QUOTES | ENT_HTML5)) ?? '');

        return ['title' => $clean($title), 'url' => $url, 'snippet' => $clean($snippet)];
    }

    /**
     * Fetch the readable text of the most useful result pages.
     * Social sites and pages that refuse us are skipped; their snippet is still used.
     *
     * @param  array<int, array{title:string, url:string, snippet:string}>  $results
     * @return array<int, array{title:string, url:string, snippet:string, text:string}>
     */
    public function readPages(array $results, int $max = 4): array
    {
        $read = 0;
        foreach ($results as $i => $r) {
            $results[$i]['text'] = '';
            if ($read >= $max || in_array(LinkClassifier::kind($r['url']), ['instagram', 'facebook', 'social'], true)) {
                continue;
            }
            try {
                UrlGuard::check($r['url']);
                $res = Http::withHeaders(['User-Agent' => self::UA, 'Accept-Language' => 'en-IN,en;q=0.9'])
                    ->connectTimeout(5)->timeout(10)
                    ->withOptions(['allow_redirects' => ['max' => 4, 'on_redirect' => fn ($q, $s, $uri) => UrlGuard::check((string) $uri)]])
                    ->get($r['url']);
                if ($res->successful() && str_contains(strtolower($res->header('Content-Type')), 'html')) {
                    $x = $this->html->extract(substr($res->body(), 0, 2_000_000));
                    $results[$i]['text'] = mb_substr($x['text'], 0, 5000);
                    $read++;
                }
            } catch (Throwable) {
                // Skip pages we can't read.
            }
        }

        return $results;
    }

    private function realUrl(string $href): ?string
    {
        if (str_starts_with($href, '//')) {
            $href = 'https:'.$href;
        }
        $parts = parse_url($href);
        if (($parts['host'] ?? '') === 'duckduckgo.com' && str_starts_with($parts['path'] ?? '', '/l/')) {
            parse_str($parts['query'] ?? '', $q);
            $href = $q['uddg'] ?? '';
        }
        if (str_ends_with($parts['host'] ?? '', 'bing.com') && str_starts_with($parts['path'] ?? '', '/ck/')) {
            parse_str($parts['query'] ?? '', $q);
            $u = (string) ($q['u'] ?? '');
            $href = str_starts_with($u, 'a1') ? (string) base64_decode(strtr(substr($u, 2), '-_', '+/')) : '';
        }

        return filter_var($href, FILTER_VALIDATE_URL) ? $href : null;
    }
}
