<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Http\Request;
use Tests\TestCase;

/** POST /forgot-password je ograničen na 5 zahtjeva u minuti po IP adresi. */
class ThrottleBehindProxyTest extends TestCase
{
    protected bool $useDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeMail();
        $this->server = ['REMOTE_ADDR' => '10.0.0.1'];   // sve dolazi preko proxyja
    }

    protected function tearDown(): void
    {
        Request::trustProxies([]);

        parent::tearDown();
    }

    private function forgot(string $clientIp): int
    {
        return $this->post('/forgot-password', ['email' => 'nobody@test.dev'], ['X-Forwarded-For' => $clientIp])->status();
    }

    public function testEveryoneSharesOneLimitWhenProxyIsNotTrusted(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertNotSame(429, $this->forgot('203.0.113.1'));
        }

        // "drugi klijent" je za aplikaciju isti proxy, pa je blokiran zbog tuđih zahtjeva
        $this->assertSame(429, $this->forgot('203.0.113.2'));
    }

    public function testEachClientHasItsOwnLimitWhenProxyIsTrusted(): void
    {
        Request::trustProxies('10.0.0.0/8');

        for ($i = 0; $i < 5; $i++) {
            $this->assertNotSame(429, $this->forgot('203.0.113.1'));
        }

        $this->assertSame(429, $this->forgot('203.0.113.1'), 'prvi klijent je potrošio svoj limit');
        $this->assertNotSame(429, $this->forgot('203.0.113.2'), 'drugi klijent nije pogođen');
    }

    public function testClientCannotDodgeTheLimitByInventingForwardedAddresses(): void
    {
        Request::trustProxies('10.0.0.0/8');

        // proxy dopisuje pravu adresu zdesna; ono što klijent doda slijeva se ignoriše
        for ($i = 0; $i < 5; $i++) {
            $this->assertNotSame(429, $this->forgot("1.1.1.$i, 203.0.113.1"));
        }

        $this->assertSame(429, $this->forgot('9.9.9.9, 203.0.113.1'));
    }
}
