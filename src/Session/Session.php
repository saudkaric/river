<?php

declare(strict_types=1);

namespace River\Core\Session;

class Session
{
    private bool $started = false;

    /** Podaci sesije: kod 'file' drivera referenca na $_SESSION, kod 'array' drivera običan niz. */
    private array $data = [];

    public function __construct(
        private string $path,
        private bool $secure = false,
        private int $lifetime = 7200,
        private string $driver = 'file',
    ) {}

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        if ($this->driver === 'array') {
            $this->started = true;
            $this->boot();

            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            $this->data = &$_SESSION;
            $this->started = true;

            return;
        }

        if (!is_dir($this->path)) {
            mkdir($this->path, 0777, true);
        }

        session_save_path($this->path);
        session_name('river_session');

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
        ini_set('session.gc_maxlifetime', (string) $this->lifetime);

        session_set_cookie_params([
            'lifetime' => $this->lifetime,
            'path'     => '/',
            'secure'   => $this->secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();

        $this->data = &$_SESSION;
        $this->started = true;
        $this->boot();
    }

    /**
     * Array driver: zovi prije svakog sljedećeg "requesta" u istom procesu (testovi),
     * da flash podaci stare kao u pravom životnom ciklusu.
     */
    public function nextRequest(): void
    {
        if (!$this->started) {
            $this->start();

            return;
        }

        if ($this->driver === 'array') {
            $this->ageFlash();
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function has(string $key): bool
    {
        return isset($this->data[$key]);
    }

    public function forget(string $key): void
    {
        unset($this->data[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function all(): array
    {
        return $this->data;
    }

    /** Podatak vidljiv samo u sljedećem requestu. */
    public function flash(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
        $this->data['_flash']['new'][] = $key;
    }

    public function token(): string
    {
        $this->start();

        return $this->data['_token'];
    }

    /** Zovi poslije logina (sprječava session fixation). */
    public function regenerate(): void
    {
        if ($this->driver === 'array') {
            return;
        }

        session_regenerate_id(true);
    }

    /** Zovi pri logoutu. */
    public function invalidate(): void
    {
        $this->data = [];

        if ($this->driver !== 'array') {
            session_regenerate_id(true);
        }

        $this->data['_token'] = bin2hex(random_bytes(20));
    }

    private function boot(): void
    {
        $this->ageFlash();

        if (!isset($this->data['_token'])) {
            $this->data['_token'] = bin2hex(random_bytes(20));
        }
    }

    private function ageFlash(): void
    {
        foreach ($this->data['_flash']['old'] ?? [] as $key) {
            unset($this->data[$key]);
        }

        $this->data['_flash'] = [
            'old' => $this->data['_flash']['new'] ?? [],
            'new' => [],
        ];
    }
}
