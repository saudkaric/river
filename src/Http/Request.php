<?php

declare(strict_types=1);

namespace River\Core\Http;

use River\Core\Validation\Validator;

class Request
{
    private array $routeParams = [];

    public function __construct(
        private string $method,
        private string $uri,
        private array $query = [],
        private array $body = [],
        private array $headers = [],
    ) {}

    public static function capture(): static
    {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        $body = $_POST;
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode(file_get_contents('php://input'), true);
            $body = is_array($decoded) ? $decoded : [];
        }

        // HTML forme znaju samo GET/POST: <input type="hidden" name="_method" value="PUT">
        if ($method === 'POST' && is_string($body['_method'] ?? null)) {
            $override = strtoupper($body['_method']);

            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $override;
            }
        }

        return new static($method, '/' . trim($uri, '/'), $_GET, $body, getallheaders() ?: []);
    }

    public function method(): string  { return $this->method; }
    public function uri(): string     { return $this->uri; }
    public function body(): array     { return $this->body; }
    public function headers(): array  { return $this->headers; }

    public function ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        return $key === null ? $this->query : ($this->query[$key] ?? $default);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function all(): array
    {
        return $this->body + $this->query;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    public function only(array $keys): array
    {
        return array_intersect_key($this->all(), array_flip($keys));
    }

    public function except(array $keys): array
    {
        return array_diff_key($this->all(), array_flip($keys));
    }

    public function header(string $key, mixed $default = null): mixed
    {
        $headers = array_change_key_case($this->headers);

        return $headers[strtolower($key)] ?? $default;
    }

    public function bearerToken(): ?string
    {
        if (preg_match('/^Bearer\s+(\S+)$/i', (string) $this->header('Authorization', ''), $m)) {
            return $m[1];
        }

        return null;
    }

    public function expectsJson(): bool
    {
        return str_contains((string) $this->header('Accept', ''), 'application/json')
            || $this->uri === '/api'
            || str_starts_with($this->uri, '/api/');
    }

    // ---------- route parametri ----------

    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function routeParams(): array
    {
        return $this->routeParams;
    }

    /** Sirova vrijednost iz URL-a, npr. $request->route('user') => "5". */
    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    /** Vraća validirane podatke ili baca ValidationException. */
    public function validate(array $rules, array $messages = []): array
    {
        return (new Validator($this->all(), $rules, $messages))->validate();
    }
}
