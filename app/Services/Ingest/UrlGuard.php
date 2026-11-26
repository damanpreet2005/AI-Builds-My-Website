<?php

namespace App\Services\Ingest;

/**
 * Blocks server-side request forgery: we only fetch public http(s) addresses,
 * never localhost, private networks, or cloud metadata endpoints.
 */
class UrlGuard
{
    public static function check(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('Only http and https links can be read.');
        }
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new UnsafeUrlException('This link points to a private address.');
        }
        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443, 8080, 8443], true)) {
            throw new UnsafeUrlException('This link uses an unusual port and can’t be read.');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);
        if ($ips === []) {
            throw new UnsafeUrlException('This website’s address doesn’t exist. Check the link for typos.');
        }
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new UnsafeUrlException('This link points to a private address.');
            }
        }
    }

    /** @return string[] */
    private static function resolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        $v6 = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($v6 as $r) {
            if (! empty($r['ipv6'])) {
                $ips[] = $r['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    /** Add https:// when the owner typed "example.com". Returns null if it can't be a URL. */
    public static function normalize(string $input): ?string
    {
        $url = trim($input);
        if ($url === '') {
            return null;
        }
        if (str_starts_with($url, '@')) {
            return null; // a bare handle, not a link
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://'.ltrim($url, '/');
        }
        $parts = parse_url($url);
        if (! $parts || empty($parts['host']) || ! str_contains($parts['host'], '.')) {
            return null;
        }
        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $url;
    }
}
