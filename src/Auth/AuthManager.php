<?php

declare(strict_types=1);

namespace River\Core\Auth;

use River\Core\Config\Config;
use River\Core\Database\Model;
use River\Core\Session\Session;

class AuthManager
{
    private ?Model $user = null;
    private bool $resolved = false;

    public function __construct(private Session $session, private Config $config) {}

    private function model(): string
    {
        return $this->config->get('auth.model');
    }

    /** Provjerava kredencijale bez sesije (koristi ga i web attempt() i API). */
    public function validate(array $credentials): ?Model
    {
        $password = (string) ($credentials['password'] ?? '');
        unset($credentials['password']);

        $model = $this->model();
        $query = $model::query();

        foreach ($credentials as $column => $value) {
            $query->where($column, $value);
        }

        $user = $query->first();

        if ($user === null) {
            password_hash($password, PASSWORD_DEFAULT); // izjednači vrijeme odgovora (user enumeration)

            return null;
        }

        $hash = $user->password;

        if (!is_string($hash) || !password_verify($password, $hash)) {
            return null;
        }

        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $user->password = password_hash($password, PASSWORD_DEFAULT);
            $user->save();
        }

        return $user;
    }

    /** attempt(['email' => ..., 'password' => ...]) */
    public function attempt(array $credentials): bool
    {
        $user = $this->validate($credentials);

        if ($user === null) {
            return false;
        }

        $this->login($user);

        return true;
    }

    public function login(Model $user): void
    {
        $this->session->start();
        $this->session->regenerate(); // sprječava session fixation
        $this->session->put('_auth_id', $user->{$user->primaryKey()});

        $this->user = $user;
        $this->resolved = true;
    }

    /** Za token auth: korisnik važi samo za ovaj request, bez sesije. */
    public function setUser(Model $user): void
    {
        $this->user = $user;
        $this->resolved = true;
    }

    /** Vraća korisnika samo ako je već utvrđen (ne pokreće sesiju). */
    public function resolvedUser(): ?Model
    {
        return $this->resolved ? $this->user : null;
    }

    /** Zaboravlja keširanog korisnika; sljedeći user() ponovo čita sesiju (koriste testovi). */
    public function flush(): void
    {
        $this->user = null;
        $this->resolved = false;
    }

    public function logout(): void
    {
        $this->session->start();
        $this->session->invalidate();

        $this->user = null;
        $this->resolved = true;
    }

    public function user(): ?Model
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;
        $this->session->start();

        $id = $this->session->get('_auth_id');

        if ($id === null) {
            return null;
        }

        $model = $this->model();
        $this->user = $model::find($id);

        if ($this->user === null) {
            $this->session->forget('_auth_id');
        }

        return $this->user;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return !$this->check();
    }

    public function id(): int|string|null
    {
        $user = $this->user();

        return $user?->{$user->primaryKey()};
    }
}
