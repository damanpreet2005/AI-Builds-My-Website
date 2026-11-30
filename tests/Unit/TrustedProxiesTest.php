<?php

namespace Tests\Unit;

use App\Support\Proxies;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

/**
 * Rate limits are keyed on $request->ip(), so a visitor must not be able to
 * choose it by sending their own X-Forwarded-For header.
 */
class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        TrustProxies::at(Proxies::PRIVATE_RANGES);
        TrustProxies::withHeaders(Proxies::HEADERS);
    }

    protected function tearDown(): void
    {
        TrustProxies::flushState();
        Request::setTrustedProxies([], -1);
    }

    private function through(string $remote, array $headers): Request
    {
        $server = ['REMOTE_ADDR' => $remote, 'HTTP_HOST' => 'app.example'];
        foreach ($headers as $k => $v) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $request = Request::create('http://app.example/projects', 'POST', [], [], [], $server);

        return (new TrustProxies)->handle($request, fn (Request $r) => $r);
    }

    public function test_spoofed_forwarded_for_is_ignored_when_the_edge_appends_the_real_ip(): void
    {
        // The visitor sent "203.0.113.7"; Railway's edge (private address) appended the real IP.
        $r = $this->through('10.0.0.2', ['X-Forwarded-For' => '203.0.113.7, 198.51.100.20']);
        $this->assertSame('198.51.100.20', $r->ip());
    }

    public function test_each_spoofed_value_still_maps_to_the_same_real_ip(): void
    {
        $a = $this->through('10.0.0.2', ['X-Forwarded-For' => '203.0.113.7, 198.51.100.20']);
        $b = $this->through('10.0.0.2', ['X-Forwarded-For' => '192.0.2.99, 198.51.100.20']);
        $this->assertSame($a->ip(), $b->ip(), 'changing the spoofed value must not change the throttle identity');
    }

    public function test_direct_public_client_cannot_claim_another_ip(): void
    {
        $r = $this->through('198.51.100.99', ['X-Forwarded-For' => '203.0.113.7']);
        $this->assertSame('198.51.100.99', $r->ip());
    }

    public function test_https_is_detected_from_the_edge(): void
    {
        $r = $this->through('10.0.0.2', ['X-Forwarded-For' => '198.51.100.20', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Port' => '443']);
        $this->assertTrue($r->isSecure());
    }

    public function test_forwarded_host_is_not_trusted(): void
    {
        $r = $this->through('10.0.0.2', ['X-Forwarded-For' => '198.51.100.20', 'X-Forwarded-Host' => 'attacker.example']);
        $this->assertSame('app.example', $r->getHost());
    }
}
