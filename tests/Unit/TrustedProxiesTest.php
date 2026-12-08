<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Http\Request;

class TrustedProxiesTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::trustProxies([]);

        parent::tearDown();
    }

    private function request(string $remote, array $headers = [], array $server = []): Request
    {
        return new Request('GET', '/', [], [], $headers, ['REMOTE_ADDR' => $remote] + $server);
    }

    public function testForwardedHeaderIsIgnoredWhenNoProxyIsTrusted(): void
    {
        $request = $this->request('10.0.0.1', ['X-Forwarded-For' => '203.0.113.7']);

        $this->assertSame('10.0.0.1', $request->ip());
    }

    public function testForwardedHeaderIsIgnoredWhenRemoteIsNotTrusted(): void
    {
        Request::trustProxies('10.0.0.1');

        $request = $this->request('198.51.100.9', ['X-Forwarded-For' => '203.0.113.7']);

        $this->assertSame('198.51.100.9', $request->ip(), 'klijent koji nije proxy ne može lagati o IP-u');
    }

    public function testClientIpComesFromForwardedHeaderBehindTrustedProxy(): void
    {
        Request::trustProxies('10.0.0.1');

        $this->assertSame('203.0.113.7', $this->request('10.0.0.1', ['X-Forwarded-For' => '203.0.113.7'])->ip());
    }

    public function testHeaderNameIsCaseInsensitive(): void
    {
        Request::trustProxies('10.0.0.1');

        $this->assertSame('203.0.113.7', $this->request('10.0.0.1', ['x-forwarded-for' => '203.0.113.7'])->ip());
    }

    public function testRightmostUntrustedAddressWinsSoSpoofedEntriesAreIgnored(): void
    {
        Request::trustProxies(['10.0.0.1', '10.0.0.2']);

        // klijent je poslao lažni "1.2.3.4"; prvi proxy je dopisao stvarnu adresu
        $request = $this->request('10.0.0.2', ['X-Forwarded-For' => '1.2.3.4, 203.0.113.7, 10.0.0.1']);

        $this->assertSame('203.0.113.7', $request->ip());
    }

    public function testChainOfOnlyTrustedProxiesReturnsTheFirstEntry(): void
    {
        Request::trustProxies('10.0.0.0/8');

        $this->assertSame('10.1.1.1', $this->request('10.0.0.2', ['X-Forwarded-For' => '10.1.1.1, 10.0.0.1'])->ip());
    }

    public function testGarbageInForwardedHeaderFallsBackToRemoteAddress(): void
    {
        Request::trustProxies('10.0.0.1');

        $this->assertSame('10.0.0.1', $this->request('10.0.0.1', ['X-Forwarded-For' => 'not-an-ip'])->ip());
        $this->assertSame('10.0.0.1', $this->request('10.0.0.1', ['X-Forwarded-For' => '203.0.113.7, <script>'])->ip());
        $this->assertSame('10.0.0.1', $this->request('10.0.0.1', ['X-Forwarded-For' => ''])->ip());
    }

    public function testCidrRanges(): void
    {
        Request::trustProxies('10.0.0.0/8, 192.168.1.0/24');

        $this->assertSame('203.0.113.7', $this->request('10.200.3.4', ['X-Forwarded-For' => '203.0.113.7'])->ip());
        $this->assertSame('203.0.113.7', $this->request('192.168.1.50', ['X-Forwarded-For' => '203.0.113.7'])->ip());
        $this->assertSame('192.168.2.50', $this->request('192.168.2.50', ['X-Forwarded-For' => '203.0.113.7'])->ip());
        $this->assertSame('11.0.0.1', $this->request('11.0.0.1', ['X-Forwarded-For' => '203.0.113.7'])->ip());
    }

    public function testNonByteAlignedCidr(): void
    {
        Request::trustProxies('172.16.0.0/12');

        $this->assertSame('203.0.113.7', $this->request('172.31.255.1', ['X-Forwarded-For' => '203.0.113.7'])->ip());
        $this->assertSame('172.32.0.1', $this->request('172.32.0.1', ['X-Forwarded-For' => '203.0.113.7'])->ip());
    }

    public function testIpv6(): void
    {
        Request::trustProxies('2001:db8::/32');

        $this->assertSame('203.0.113.7', $this->request('2001:db8::1', ['X-Forwarded-For' => '203.0.113.7'])->ip());
        $this->assertSame('2001:db9::1', $this->request('2001:db9::1', ['X-Forwarded-For' => '203.0.113.7'])->ip());
        $this->assertSame('10.0.0.1', $this->request('10.0.0.1', ['X-Forwarded-For' => '2001:db8:1::5'])->ip(), 'IPv4 adresa nije u IPv6 rasponu');
    }

    public function testWildcardTrustsEveryone(): void
    {
        Request::trustProxies('*');

        $this->assertSame('203.0.113.7', $this->request('198.51.100.9', ['X-Forwarded-For' => '203.0.113.7'])->ip());
    }

    public function testInvalidCidrNeverMatches(): void
    {
        Request::trustProxies(['10.0.0.0/abc', '10.0.0.0/99', 'garbage/8']);

        $this->assertSame('10.0.0.1', $this->request('10.0.0.1', ['X-Forwarded-For' => '203.0.113.7'])->ip());
    }

    public function testProxiesCanBeGivenAsCommaSeparatedString(): void
    {
        Request::trustProxies(' 10.0.0.1 , 10.0.0.2 ,, ');

        $this->assertSame('203.0.113.7', $this->request('10.0.0.2', ['X-Forwarded-For' => '203.0.113.7'])->ip());
    }

    // ---------- https ----------

    public function testIsSecureFromHttpsServerVariable(): void
    {
        $this->assertTrue($this->request('1.1.1.1', [], ['HTTPS' => 'on'])->isSecure());
        $this->assertTrue($this->request('1.1.1.1', [], ['HTTPS' => '1'])->isSecure());
        $this->assertFalse($this->request('1.1.1.1', [], ['HTTPS' => 'off'])->isSecure());
        $this->assertFalse($this->request('1.1.1.1')->isSecure());
    }

    public function testForwardedProtoCountsOnlyFromTrustedProxy(): void
    {
        $headers = ['X-Forwarded-Proto' => 'https'];

        $this->assertFalse($this->request('10.0.0.1', $headers)->isSecure(), 'proxy nije trusted');

        Request::trustProxies('10.0.0.1');

        $this->assertTrue($this->request('10.0.0.1', $headers)->isSecure());
        $this->assertSame('https', $this->request('10.0.0.1', $headers)->scheme());
        $this->assertFalse($this->request('198.51.100.9', $headers)->isSecure(), 'klijent nije proxy');
        $this->assertSame('http', $this->request('10.0.0.1', ['X-Forwarded-Proto' => 'http'])->scheme());
    }
}
