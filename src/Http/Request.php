<?php

declare(strict_types=1);

namespace River\Core\Http;

use River\Core\Validation\Validator;

class Request
{
    private array $routeParams = [];

    /** @var string[] IP adrese, CIDR rasponi ili "*" kojima vjerujemo da šalju ispravan X-Forwarded-* */
    private static array $trustedProxies = [];

    public function __construct(
        private string $method,
        private string $uri,
        private array $query = [],
        private array $body = [],
        private array $headers = [],
        private array $server = [],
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

        return new static($method, '/' . trim($uri, '/'), $_GET, $body, getallheaders() ?: [], $_SERVER);
    }

    public function method(): string  { return $this->method; }
    public function uri(): string     { return $this->uri; }
    public function body(): array     { return $this->body; }
    public function headers(): array  { return $this->headers; }

    /**
     * Adresa klijenta. X-Forwarded-For se uvažava samo ako zahtjev dolazi sa proxyja kojem vjerujemo
     * (TRUSTED_PROXIES), i to zdesna: prva adresa koja nije naš proxy je klijent, pa lažni unosi
     * koje klijent dopiše slijeva ne mogu zaobići rate limiting.
     */
    /** @return array<string, mixed> */
    public function server(): array
    {
        return $this->server;
    }

    public function ip(): string
    {
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');

        if (!self::isTrustedProxy($remote)) {
            return $remote;
        }

        $forwarded = $this->header('X-Forwarded-For');

        if (!is_string($forwarded) || trim($forwarded) === '') {
            return $remote;
        }

        $chain = array_map('trim', explode(',', $forwarded));

        foreach (array_reverse($chain) as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP) === false) {
                return $remote;
            }

            if (!self::isTrustedProxy($candidate)) {
                return $candidate;
            }
        }

        return $chain[0];   // u lancu su samo naši proxyji
    }

    public function isSecure(): bool
    {
        $https = strtolower((string) ($this->server['HTTPS'] ?? ''));

        if ($https !== '' && $https !== 'off') {
            return true;
        }

        if (!self::isTrustedProxy((string) ($this->server['REMOTE_ADDR'] ?? ''))) {
            return false;
        }

        $proto = strtolower(trim(explode(',', (string) $this->header('X-Forwarded-Proto', ''))[0]));

        return $proto === 'https';
    }

    public function scheme(): string
    {
        return $this->isSecure() ? 'https' : 'http';
    }

    /** trustProxies('10.0.0.0/8, 192.168.1.5') ili trustProxies(['10.0.0.1']); '*' = svi (samo ako je app dostupna isključivo preko proxyja). */
    public static function trustProxies(array|string $proxies): void
    {
        if (is_string($proxies)) {
            $proxies = explode(',', $proxies);
        }

        self::$trustedProxies = array_values(array_filter(array_map('trim', $proxies), fn($p) => $p !== ''));
    }

    private static function isTrustedProxy(string $ip): bool
    {
        foreach (self::$trustedProxies as $proxy) {
            if ($proxy === '*' || $proxy === $ip || (str_contains($proxy, '/') && self::inCidr($ip, $proxy))) {
                return true;
            }
        }

        return false;
    }

    private static function inCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr, 2);

        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin) || !ctype_digit($bits)) {
            return false;
        }

        $bits = (int) $bits;

        if ($bits > strlen($ipBin) * 8) {
            return false;
        }

        $bytes = intdiv($bits, 8);

        if ($bytes > 0 && substr($ipBin, 0, $bytes) !== substr($subnetBin, 0, $bytes)) {
            return false;
        }

        $rest = $bits % 8;

        if ($rest === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($ipBin[$bytes]) & $mask) === (ord($subnetBin[$bytes]) & $mask);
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
