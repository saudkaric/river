<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Http\Request;

class RequestTest extends TestCase
{
    private function request(array $query = [], array $body = [], array $headers = [], string $uri = '/users'): Request
    {
        return new Request('POST', $uri, $query, $body, $headers);
    }

    public function testMethodAndUri(): void
    {
        $request = new Request('PUT', '/admin/users/5');

        $this->assertSame('PUT', $request->method());
        $this->assertSame('/admin/users/5', $request->uri());
    }

    public function testBodyWinsOverQueryForInput(): void
    {
        $request = $this->request(['page' => '2', 'name' => 'from-query'], ['name' => 'from-body']);

        $this->assertSame('from-body', $request->input('name'));
        $this->assertSame('2', $request->input('page'));
        $this->assertSame('fallback', $request->input('missing', 'fallback'));
    }

    public function testQueryReadsOnlyQueryString(): void
    {
        $request = $this->request(['page' => '2'], ['page' => '9']);

        $this->assertSame('2', $request->query('page'));
        $this->assertSame(['page' => '2'], $request->query());
        $this->assertNull($request->query('missing'));
    }

    public function testAllMergesBodyAndQuery(): void
    {
        $request = $this->request(['a' => '1'], ['b' => '2']);

        $this->assertSame(['b' => '2', 'a' => '1'], $request->all());
    }

    public function testHasOnlyAndExcept(): void
    {
        $request = $this->request([], ['name' => 'Saud', 'email' => 's@x.dev', 'password' => 'secret', 'empty' => null]);

        $this->assertTrue($request->has('name'));
        $this->assertTrue($request->has('empty'));    // postoji, iako je null
        $this->assertFalse($request->has('missing'));

        $this->assertSame(['name' => 'Saud', 'email' => 's@x.dev'], $request->only(['name', 'email']));
        $this->assertArrayNotHasKey('password', $request->except(['password']));
        $this->assertArrayHasKey('name', $request->except(['password']));
    }

    public function testHeadersAreCaseInsensitive(): void
    {
        $request = $this->request(headers: ['Content-Type' => 'application/json', 'X-Custom' => 'yes']);

        $this->assertSame('application/json', $request->header('content-type'));
        $this->assertSame('yes', $request->header('x-CUSTOM'));
        $this->assertSame('default', $request->header('Missing', 'default'));
    }

    public function testBearerToken(): void
    {
        $this->assertSame('abc123', $this->request(headers: ['Authorization' => 'Bearer abc123'])->bearerToken());
        $this->assertSame('abc123', $this->request(headers: ['authorization' => 'bearer abc123'])->bearerToken());
        $this->assertNull($this->request(headers: ['Authorization' => 'Basic abc123'])->bearerToken());
        $this->assertNull($this->request(headers: ['Authorization' => 'Bearer '])->bearerToken());
        $this->assertNull($this->request()->bearerToken());
    }

    public function testExpectsJson(): void
    {
        $this->assertTrue($this->request(headers: ['Accept' => 'application/json'])->expectsJson());
        $this->assertTrue($this->request(uri: '/api')->expectsJson());
        $this->assertTrue($this->request(uri: '/api/users')->expectsJson());
        $this->assertFalse($this->request(uri: '/apiary')->expectsJson());
        $this->assertFalse($this->request(headers: ['Accept' => 'text/html'])->expectsJson());
    }

    public function testRouteParams(): void
    {
        $request = $this->request();
        $request->setRouteParams(['user' => '5']);

        $this->assertSame('5', $request->route('user'));
        $this->assertSame('none', $request->route('missing', 'none'));
        $this->assertSame(['user' => '5'], $request->routeParams());
    }

    public function testIpFallsBackWhenNotBehindWebServer(): void
    {
        $this->assertSame('0.0.0.0', $this->request()->ip());
    }
}
