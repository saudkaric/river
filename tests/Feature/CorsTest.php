<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Config\Config;
use Tests\TestCase;

class CorsTest extends TestCase
{
    private const ORIGIN = 'https://app.example.com';

    private function config(string $key, mixed $value): void
    {
        $this->app->make(Config::class)->set($key, $value);
    }

    private function fromOrigin(string $origin = self::ORIGIN): array
    {
        return ['Origin' => $origin];
    }

    private function preflight(string $uri, string $method = 'POST', ?string $headers = null, string $origin = self::ORIGIN): \River\Core\Testing\TestResponse
    {
        $request = ['Origin' => $origin, 'Access-Control-Request-Method' => $method];

        if ($headers !== null) {
            $request['Access-Control-Request-Headers'] = $headers;
        }

        return $this->call('OPTIONS', $uri, [], $request);
    }

    // ---------- kada se CORS primjenjuje ----------

    public function testRequestWithoutOriginGetsNoCorsHeaders(): void
    {
        $this->getJson('/api/ping')
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin')
            ->assertHeaderMissing('Access-Control-Expose-Headers');
    }

    public function testPathsOutsideTheConfiguredOnesAreIgnored(): void
    {
        $this->get('/login', $this->fromOrigin())
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function testPathsAreConfigurable(): void
    {
        $this->config('cors.paths', ['*']);

        $this->get('/login', $this->fromOrigin())
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    // ---------- obični zahtjevi ----------

    public function testWildcardOriginOnSimpleRequest(): void
    {
        $this->getJson('/api/ping', $this->fromOrigin())
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeaderMissing('Vary')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }

    public function testExposedHeadersAreListed(): void
    {
        $response = $this->getJson('/api/ping', $this->fromOrigin());

        $this->assertStringContainsString('X-RateLimit-Limit', $response->header('Access-Control-Expose-Headers'));
        $this->assertStringContainsString('Retry-After', $response->header('Access-Control-Expose-Headers'));
    }

    public function testErrorResponsesCarryCorsHeaders(): void
    {
        $this->getJson('/api/nope', $this->fromOrigin())
            ->assertStatus(404)
            ->assertHeader('Access-Control-Allow-Origin', '*');

        $this->getJson('/api/me', $this->fromOrigin())
            ->assertStatus(401)
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function testRateLimitResponseCarriesCorsAndRetryAfter(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/login', [], $this->fromOrigin());
        }

        $response = $this->postJson('/api/login', [], $this->fromOrigin())
            ->assertStatus(429)
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Retry-After');

        $this->assertStringContainsString('Retry-After', $response->header('Access-Control-Expose-Headers'));
    }

    // ---------- preflight ----------

    public function testPreflightIsAnsweredBeforeRouting(): void
    {
        $response = $this->preflight('/api/users', 'POST', 'authorization, content-type')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('Access-Control-Allow-Headers', 'authorization, content-type')
            ->assertHeader('Access-Control-Max-Age', '600');

        $this->assertSame('', $response->content());
        $this->assertStringContainsString('POST', $response->header('Access-Control-Allow-Methods'));
        $this->assertStringContainsString('DELETE', $response->header('Access-Control-Allow-Methods'));
        $this->assertStringContainsString('Access-Control-Request-Headers', $response->header('Vary'));
        $this->assertNull($response->header('Access-Control-Expose-Headers'));
    }

    public function testPreflightWorksEvenForRoutesThatDoNotExist(): void
    {
        $this->preflight('/api/nope')->assertStatus(204);
    }

    public function testOptionsWithoutRequestMethodIsNotAPreflight(): void
    {
        $this->call('OPTIONS', '/api/ping', [], $this->fromOrigin())
            ->assertStatus(405)
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function testPreflightOmitsAllowHeadersWhenNoneRequested(): void
    {
        $this->preflight('/api/users')
            ->assertStatus(204)
            ->assertHeaderMissing('Access-Control-Allow-Headers');
    }

    public function testExplicitAllowedHeadersAreSentAsConfigured(): void
    {
        $this->config('cors.allowed_headers', ['Authorization', 'Content-Type']);

        $this->preflight('/api/users', 'POST', 'x-whatever')
            ->assertHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type');
    }

    public function testWildcardMethodsEchoTheRequestedMethod(): void
    {
        $this->config('cors.allowed_methods', ['*']);

        $this->preflight('/api/users', 'PATCH')
            ->assertHeader('Access-Control-Allow-Methods', 'PATCH');
    }

    public function testMaxAgeCanBeDisabled(): void
    {
        $this->config('cors.max_age', 0);

        $this->preflight('/api/users')->assertHeaderMissing('Access-Control-Max-Age');
    }

    // ---------- origini ----------

    public function testOnlyListedOriginsAreAllowed(): void
    {
        $this->config('cors.allowed_origins', [self::ORIGIN]);

        $this->getJson('/api/ping', $this->fromOrigin())
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
            ->assertHeader('Vary', 'Origin');
    }

    public function testUnlistedOriginIsServedButWithoutCorsHeaders(): void
    {
        $this->config('cors.allowed_origins', [self::ORIGIN]);

        $this->getJson('/api/ping', $this->fromOrigin('https://evil.test'))
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function testUnlistedOriginPreflightIsRejected(): void
    {
        $this->config('cors.allowed_origins', [self::ORIGIN]);

        $this->preflight('/api/users', 'POST', null, 'https://evil.test')
            ->assertStatus(403)
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function testOriginComparisonIgnoresCase(): void
    {
        $this->config('cors.allowed_origins', ['https://APP.example.com']);

        $this->getJson('/api/ping', $this->fromOrigin('https://app.example.com'))
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');
    }

    public function testOriginPatterns(): void
    {
        $this->config('cors.allowed_origins', ['https://*.example.com']);

        $this->getJson('/api/ping', $this->fromOrigin('https://a.example.com'))
            ->assertHeader('Access-Control-Allow-Origin', 'https://a.example.com');

        $this->getJson('/api/ping', $this->fromOrigin('https://example.com.evil.org'))
            ->assertHeaderMissing('Access-Control-Allow-Origin');

        $this->getJson('/api/ping', $this->fromOrigin('http://a.example.com'))
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    // ---------- credentials ----------

    public function testCredentialsEchoTheOriginInsteadOfWildcard(): void
    {
        $this->config('cors.supports_credentials', true);

        $this->getJson('/api/ping', $this->fromOrigin())
            ->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true')
            ->assertHeader('Vary', 'Origin');
    }

    public function testCredentialsOnPreflight(): void
    {
        $this->config('cors.supports_credentials', true);

        $this->preflight('/api/users')
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', self::ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }
}
