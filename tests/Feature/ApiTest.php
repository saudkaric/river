<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use River\Core\Auth\ApiTokenManager;
use River\Core\Database\DB;
use River\Core\Middleware\ThrottleRequests;
use Tests\TestCase;

class ApiTest extends TestCase
{
    protected bool $useDatabase = true;

    private function signIn(): User
    {
        $user = $this->makeUser();
        $this->actingAs($user);

        return $user;
    }

    // ---------- javne rute ----------

    public function testPingIsPublicAndStateless(): void
    {
        $response = $this->getJson('/api/ping');

        $response->assertOk()->assertJsonPath('status', 'ok')->assertHeaderMissing('Set-Cookie');
        $this->assertSame('120', $response->header('X-RateLimit-Limit'));
    }

    // ---------- login ----------

    public function testLoginReturnsUsableToken(): void
    {
        $this->makeUser(['email' => 'login@test.dev']);

        $response = $this->postJson('/api/login', ['email' => 'login@test.dev', 'password' => 'password']);

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.email', 'login@test.dev')
            ->assertJsonMissing('user.password');

        $token = $response->json('token');
        $this->assertSame(64, strlen($token));

        $this->getJson('/api/me', ['Authorization' => 'Bearer ' . $token])
            ->assertOk()
            ->assertJsonPath('email', 'login@test.dev');
    }

    public function testLoginWithWrongPasswordFails(): void
    {
        $this->makeUser(['email' => 'x@test.dev']);

        $this->postJson('/api/login', ['email' => 'x@test.dev', 'password' => 'wrong'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'These credentials do not match our records.');
    }

    public function testLoginValidatesInput(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);
    }

    public function testLoginLocksOutAfterFiveFailures(): void
    {
        $this->makeUser(['email' => 'lock@test.dev']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/login', ['email' => 'lock@test.dev', 'password' => 'wrong'])->assertStatus(422);
        }

        $locked = $this->postJson('/api/login', ['email' => 'lock@test.dev', 'password' => 'password']);

        $locked->assertStatus(429);
        $this->assertNotNull($locked->header('Retry-After'));
    }

    // ---------- autentikacija ----------

    public function testProtectedRoutesRequireToken(): void
    {
        $this->getJson('/api/me')->assertStatus(401)->assertHeader('WWW-Authenticate', 'Bearer');
        $this->getJson('/api/me', ['Authorization' => 'Bearer nope'])->assertStatus(401);
        $this->getJson('/api/users')->assertStatus(401);
        $this->postJson('/api/users', ['name' => 'X'])->assertStatus(401);
    }

    public function testMeReturnsCurrentUserWithoutPassword(): void
    {
        $user = $this->signIn();

        $this->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('email', $user->email)
            ->assertJsonMissing('password');
    }

    public function testExpiredTokenIsRejected(): void
    {
        $this->signIn();

        DB::table('api_tokens')->update(['expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        $this->getJson('/api/me')->assertStatus(401);
    }

    public function testLogoutRevokesToken(): void
    {
        $this->signIn();

        $this->postJson('/api/logout')->assertOk();
        $this->getJson('/api/me')->assertStatus(401);
    }

    public function testLogoutAllRevokesEveryToken(): void
    {
        $user = $this->signIn();
        $this->app->make(ApiTokenManager::class)->create($user, 'second device');

        $this->assertSame(2, DB::table('api_tokens')->where('user_id', $user->id)->count());

        $this->postJson('/api/logout?all=1')->assertOk();

        $this->assertSame(0, DB::table('api_tokens')->where('user_id', $user->id)->count());
    }

    // ---------- users CRUD ----------

    public function testIndexIsPaginated(): void
    {
        $this->signIn();

        for ($i = 0; $i < 12; $i++) {
            $this->makeUser();
        }

        $first = $this->getJson('/api/users');

        $first->assertOk()
            ->assertJsonPath('total', 13)
            ->assertJsonPath('per_page', 10)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('current_page', 1);
        $this->assertCount(10, $first->json('data'));

        $second = $this->getJson('/api/users?page=2');

        $second->assertOk()->assertJsonPath('current_page', 2);
        $this->assertCount(3, $second->json('data'));
    }

    public function testShowIncludesRelations(): void
    {
        $this->signIn();
        $user = $this->makeUser();
        $user->posts()->create(['title' => 'Hello']);

        $this->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('posts.0.title', 'Hello')
            ->assertJsonPath('roles', [])
            ->assertJsonMissing('password');
    }

    public function testShowUnknownUserIs404(): void
    {
        $this->signIn();

        $this->getJson('/api/users/999999')->assertStatus(404)->assertJsonPath('message', 'User not found');
    }

    public function testStoreCreatesUser(): void
    {
        $this->signIn();

        $this->postJson('/api/users', ['name' => 'New Person', 'email' => 'new@test.dev'])
            ->assertStatus(201)
            ->assertJsonPath('email', 'new@test.dev');

        $this->assertTrue(User::where('email', 'new@test.dev')->exists());
    }

    public function testStoreValidates(): void
    {
        $this->signIn();

        $this->postJson('/api/users', ['name' => 'X'])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'The name must be at least 2 characters.')
            ->assertJsonPath('errors.email.0', 'The email field is required.');
    }

    public function testStoreUsesCustomUniqueMessage(): void
    {
        $this->signIn();
        $this->makeUser(['email' => 'dup@test.dev']);

        $this->postJson('/api/users', ['name' => 'Dup', 'email' => 'dup@test.dev'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'This email is already registered.');
    }

    public function testUpdate(): void
    {
        $this->signIn();
        $target = $this->makeUser(['email' => 'old@test.dev']);

        $this->putJson("/api/users/{$target->id}", ['name' => 'Renamed', 'email' => 'old@test.dev'])
            ->assertOk()
            ->assertJsonPath('name', 'Renamed');

        $this->assertSame('Renamed', User::find($target->id)->name);
    }

    public function testUpdateCannotTakeAnotherUsersEmail(): void
    {
        $this->signIn();
        $this->makeUser(['email' => 'a@test.dev']);
        $other = $this->makeUser(['email' => 'b@test.dev']);

        $this->putJson("/api/users/{$other->id}", ['name' => 'B', 'email' => 'a@test.dev'])
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'The email has already been taken.');
    }

    public function testDestroy(): void
    {
        $this->signIn();
        $target = $this->makeUser();

        $this->deleteJson("/api/users/{$target->id}")->assertNoContent();

        $this->assertNull(User::find($target->id));
    }

    // ---------- throttle ----------

    public function testThrottleBlocksAfterLimit(): void
    {
        $this->app->router()->get('/throttled', fn() => 'ok')->middleware(ThrottleRequests::with(2, 1, 'test-scope'));

        $this->getJson('/throttled')->assertOk();
        $this->getJson('/throttled')->assertOk();

        $blocked = $this->getJson('/throttled');

        $blocked->assertStatus(429);
        $this->assertNotNull($blocked->header('Retry-After'));
    }
}
