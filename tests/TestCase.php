<?php

declare(strict_types=1);

namespace Tests;

use App\Models\User;
use PHPUnit\Framework\TestCase as BaseTestCase;
use River\Core\Application;
use River\Core\Auth\ApiTokenManager;
use River\Core\Auth\AuthManager;
use River\Core\Cache\Store;
use River\Core\Database\DB;
use River\Core\Http\Request;
use River\Core\Mail\Mailer;
use River\Core\Session\Session;
use RuntimeException;
use Tests\Support\FakeDispatcher;
use Tests\Support\FakeMailer;
use Tests\Support\FakeQueue;
use Tests\Support\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected Application $app;

    /** true => svaki test radi u transakciji koja se vraća (rollback) */
    protected bool $useDatabase = false;

    protected array $defaultHeaders = [];

    /** $_SERVER vrijednosti za Request (npr. ['REMOTE_ADDR' => '10.0.0.1']). */
    protected array $server = [];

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
        // svaki call je novi "request": flash podaci stare, a korisnik se ponovo čita iz sesije
        $this->app->make(Session::class)->nextRequest();
        $this->app->make(AuthManager::class)->flush();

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
            $headers + $this->defaultHeaders + ['Host' => 'river.test'],
            $this->server,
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

    // ---------- web (sesija, CSRF, redirecti) ----------

    protected function get(string $uri, array $headers = []): TestResponse
    {
        return $this->call('GET', $uri, [], $headers);
    }

    /** Automatski dodaje CSRF token. Za test bez tokena koristi call('POST', ...). */
    protected function post(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->call('POST', $uri, $data + ['_token' => $this->csrfToken()], $headers);
    }

    protected function put(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->call('PUT', $uri, $data + ['_token' => $this->csrfToken()], $headers);
    }

    protected function delete(string $uri, array $data = [], array $headers = []): TestResponse
    {
        return $this->call('DELETE', $uri, $data + ['_token' => $this->csrfToken()], $headers);
    }

    /** Sljedeći zahtjevi dolaze "sa te stranice" (Referer), pa validacijski redirect vraća na nju. */
    protected function from(string $path): static
    {
        $this->defaultHeaders['Referer'] = 'http://river.test/' . ltrim($path, '/');

        return $this;
    }

    /** Prijavljuje korisnika kroz sesiju (kao da se ulogovao u browseru). */
    protected function loginAs(User $user): static
    {
        $this->app->make(AuthManager::class)->login($user);

        return $this;
    }

    protected function csrfToken(): string
    {
        return $this->app->make(Session::class)->token();
    }

    protected function sessionStore(): Session
    {
        $session = $this->app->make(Session::class);
        $session->start();

        return $session;
    }

    protected function fakeMail(): FakeMailer
    {
        $fake = new FakeMailer(
            $this->app->make(\River\Core\Config\Config::class),
            $this->app->make(\River\Core\View\View::class),
        );

        $this->app->instance(Mailer::class, $fake);

        return $fake;
    }

    /** Hvata događaje umjesto da ih izvršava. $only = samo ti su "fake", ostali rade normalno. */
    protected function fakeEvents(array $only = []): FakeDispatcher
    {
        $fake = new FakeDispatcher(
            $this->app,
            $this->app->make(\River\Core\Events\Dispatcher::class),
            $only,
        );

        $this->app->instance(\River\Core\Events\Dispatcher::class, $fake);

        return $fake;
    }

    /** Hvata jobove umjesto da ih upisuje u red ili izvršava. */
    protected function fakeQueue(): FakeQueue
    {
        $fake = new FakeQueue($this->app, $this->app->make(\River\Core\Config\Config::class));

        $this->app->instance(\River\Core\Queue\QueueManager::class, $fake);

        return $fake;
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
