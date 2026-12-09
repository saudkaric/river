<?php

declare(strict_types=1);

namespace River\Core\Testing;

use PHPUnit\Framework\Assert;
use River\Core\Http\Response;

class TestResponse
{
    public function __construct(public readonly Response $response) {}

    public function status(): int
    {
        return $this->response->getStatusCode();
    }

    public function content(): string
    {
        return $this->response->getContent();
    }

    public function header(string $name): ?string
    {
        foreach ($this->response->getHeaders() as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return (string) $value;
            }
        }

        return null;
    }

    public function location(): ?string
    {
        return $this->header('Location');
    }

    /** json('data.0.email') ili json() za cijeli odgovor */
    public function json(?string $path = null): mixed
    {
        [, $value] = $this->lookup($path);

        return $value;
    }

    /** @return array{0: bool, 1: mixed} [postoji li putanja, vrijednost] */
    private function lookup(?string $path): array
    {
        $data = json_decode($this->content(), true);

        Assert::assertIsArray($data, 'Response body is not JSON. Body: ' . $this->content());

        if ($path === null) {
            return [true, $data];
        }

        foreach (explode('.', $path) as $segment) {
            if (!is_array($data) || !array_key_exists($segment, $data)) {
                return [false, null];
            }

            $data = $data[$segment];
        }

        return [true, $data];
    }

    public function assertStatus(int $status): static
    {
        Assert::assertSame($status, $this->status(), "Expected HTTP $status, got {$this->status()}. Body: " . $this->content());

        return $this;
    }

    public function assertOk(): static        { return $this->assertStatus(200); }
    public function assertNoContent(): static { return $this->assertStatus(204); }

    /** assertRedirect() => bilo koji redirect, assertRedirect('/login') => tačno na tu adresu */
    public function assertRedirect(?string $to = null): static
    {
        Assert::assertContains(
            $this->status(),
            [301, 302, 303, 307, 308],
            "Expected a redirect, got HTTP {$this->status()}. Body: " . $this->content()
        );

        if ($to !== null) {
            Assert::assertSame($to, $this->location(), 'Redirect location mismatch.');
        }

        return $this;
    }

    public function assertHeader(string $name, ?string $expected = null): static
    {
        $actual = $this->header($name);

        Assert::assertNotNull($actual, "Header [$name] is missing.");

        if ($expected !== null) {
            Assert::assertSame($expected, $actual);
        }

        return $this;
    }

    public function assertHeaderMissing(string $name): static
    {
        Assert::assertNull($this->header($name), "Header [$name] should be missing.");

        return $this;
    }

    /** Traži tekst u tijelu odgovora; $escape = true => tekst se prvo escape-uje kao u view-u ({{ }}). */
    public function assertSee(string $text, bool $escape = true): static
    {
        Assert::assertStringContainsString($escape ? e($text) : $text, $this->content());

        return $this;
    }

    public function assertDontSee(string $text, bool $escape = true): static
    {
        Assert::assertStringNotContainsString($escape ? e($text) : $text, $this->content());

        return $this;
    }

    public function assertJsonPath(string $path, mixed $expected): static
    {
        [$found, $value] = $this->lookup($path);

        Assert::assertTrue($found, "JSON path [$path] not found. Body: " . $this->content());
        Assert::assertSame($expected, $value, "JSON path [$path] mismatch.");

        return $this;
    }

    public function assertJsonMissing(string $path): static
    {
        [$found] = $this->lookup($path);

        Assert::assertFalse($found, "JSON path [$path] should not exist. Body: " . $this->content());

        return $this;
    }

    public function assertJsonStructure(array $keys): static
    {
        $data = $this->json();

        foreach ($keys as $key) {
            Assert::assertArrayHasKey($key, $data);
        }

        return $this;
    }
}
