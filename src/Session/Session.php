<?php

declare(strict_types=1);

namespace River\Core\Session;

class Session
{
    private bool $started = false;

    public function __construct(
        private string $path,
        private bool $secure = false,
        private int $lifetime = 7200,
    ) {}

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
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
        $this->started = true;

        $this->ageFlash();

        if (!isset($_SESSION['_token'])) {
            $_SESSION['_token'] = bin2hex(random_bytes(20));
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    public function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    /** Podatak vidljiv samo u sljedećem requestu. */
    public function flash(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
        $_SESSION['_flash']['new'][] = $key;
    }

    public function token(): string
    {
        $this->start();

        return $_SESSION['_token'];
    }

    /** Zovi poslije logina (sprječava session fixation). */
    public function regenerate(): void
    {
        session_regenerate_id(true);
    }

    /** Zovi pri logoutu. */
    public function invalidate(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['_token'] = bin2hex(random_bytes(20));
    }

    private function ageFlash(): void
    {
        foreach ($_SESSION['_flash']['old'] ?? [] as $key) {
            unset($_SESSION[$key]);
        }

        $_SESSION['_flash'] = [
            'old' => $_SESSION['_flash']['new'] ?? [],
            'new' => [],
        ];
    }
}
