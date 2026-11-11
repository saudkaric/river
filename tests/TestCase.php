<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use PHPUnit\Framework\TestCase as BaseTestCase;
use River\Core\Application;
use River\Core\Auth\ApiTokenManager;
use River\Core\Cache\Store;
use River\Core\Database\DB;
use River\Core\Http\Request;
use RuntimeException;
use Tests\Support\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected Application $app;

    /** true => svaki test radi u transakciji koja se vraća (rollback) */
    protected bool $useDatabase = false;

    protected array $defaultHeaders = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app = new Application(dirname(__DIR__));
        $this->app->make(Store::class)->flush();

        if ($this->useDatabase) {
            $name = (string) config('database.default');
            $database = (string) config("database.connections.$name.database");

            if (!str_ends_with($database, '_test')) {
                throw new RuntimeException("Refusing to touch database [$database].");
            }

            DB::connection()->pdo()->beginTransaction();
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            if ($this->useDatabase) {
                $pdo = DB::connection()->pdo();

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }

            restore_error_handler();   // Application je registrovao svoj error handler
        }

        parent::tearDown();
    }

    // ---------- HTTP (bez weba, direktno kroz aplikaciju) ----------

    protected function call(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        $query = [];

        if (str_contains($uri, '?')) {
            [$uri, $queryString] = explode('?', $uri, 2);
            parse_str($queryString, $query);
        }

        $isGet = $method === 'GET';

        $request = new Request(
            $method,
            '/' . trim($uri, '/'),
            $isGet ? $data + $query : $query,
            $isGet ? [] : $data,
            $headers + $this->defaultHeaders,
        );

        return new TestResponse($this->app->handle($request));
    }

    protected function getJson(string $uri, array $headers = []): TestResponse
    {
        return $this->call('GET', $uri, [], $headers + ['Accept' => 'application/json']);
    }

    protected function postJson(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->call('POST', $uri, $data, $headers + ['Accept' => 'application/json']);
    }

    protected function putJson(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->call('PUT', $uri, $data, $headers + ['Accept' => 'application/json']);
    }

    protected function deleteJson(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->call('DELETE', $uri, $data, $headers + ['Accept' => 'application/json']);
    }

    /** Svi sljedeći zahtjevi u ovom testu šalju Bearer token ovog korisnika. */
    protected function actingAs(User $user): static
    {
        [$token] = $this->app->make(ApiTokenManager::class)->create($user, 'tests');
        $this->defaultHeaders['Authorization'] = 'Bearer ' . $token;

        return $this;
    }

    // ---------- fabrike ----------

    protected function makeUser(array $attributes = []): User
    {
        static $counter = 0;
        static $hash = null;

        $counter++;
        $hash ??= password_hash('password', PASSWORD_DEFAULT);   // jednom po procesu (bcrypt je spor)

        return User::create($attributes + [
            'name'     => "User {$counter}",
            'email'    => "user{$counter}@test.dev",
            'password' => $hash,
        ]);
    }
}
