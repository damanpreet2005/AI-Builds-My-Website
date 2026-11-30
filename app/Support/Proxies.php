<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Which proxies the app trusts for forwarded headers.
 *
 * Railway's edge reaches the container over its private network and appends
 * the real visitor's IP to X-Forwarded-For. Trusting only private-network
 * peers means Laravel reads X-Forwarded-For from the right and stops at the
 * first address that isn't a proxy: the IP Railway saw, not whatever the
 * visitor typed into the header. Rate limits are keyed on that IP.
 *
 * Only the client IP, scheme and port are taken from proxies. Host and
 * prefix are not, so a forged X-Forwarded-Host can't change generated URLs.
 * Override the list with TRUSTED_PROXIES (comma-separated CIDRs) if needed.
 */
class Proxies
{
    public const PRIVATE_RANGES = [
        '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10', '127.0.0.0/8',
        'fc00::/7', 'fe80::/10', '::1/128',
    ];

    public const HEADERS = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_PROTO
        | Request::HEADER_X_FORWARDED_PORT;

    /** @return string[] */
    public static function trusted(): array
    {
        $env = trim((string) env('TRUSTED_PROXIES', ''));

        return $env === '' ? self::PRIVATE_RANGES : array_values(array_filter(array_map('trim', explode(',', $env))));
    }
}
