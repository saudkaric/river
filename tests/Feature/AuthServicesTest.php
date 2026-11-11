<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Auth\ApiTokenManager;
use River\Core\Auth\AuthManager;
use River\Core\Auth\PasswordBroker;
use River\Core\Database\DB;
use Tests\TestCase;

class AuthServicesTest extends TestCase
{
    protected bool $useDatabase = true;

    // ---------- AuthManager::validate ----------

    public function testValidateCredentials(): void
    {
        $user = $this->makeUser(['email' => 'auth@test.dev']);
        $auth = $this->app->make(AuthManager::class);

        $this->assertSame($user->id, $auth->validate(['email' => 'auth@test.dev', 'password' => 'password'])->id);
        $this->assertNull($auth->validate(['email' => 'auth@test.dev', 'password' => 'wrong']));
        $this->assertNull($auth->validate(['email' => 'nobody@test.dev', 'password' => 'password']));
    }

    // ---------- ApiTokenManager ----------

    public function testTokenIsStoredHashedAndResolvesUser(): void
    {
        $user = $this->makeUser();
        $tokens = $this->app->make(ApiTokenManager::class);

        [$plain, $expires] = $tokens->create($user, 'phpunit');

        $this->assertSame(64, strlen($plain));
        $this->assertNotNull($expires);
        $this->assertTrue(DB::table('api_tokens')->where('token', hash('sha256', $plain))->exists());
        $this->assertFalse(DB::table('api_tokens')->where('token', $plain)->exists());

        $this->assertSame($user->id, $tokens->userFor($plain)->id);
        $this->assertNull($tokens->userFor('not-a-token'));
        $this->assertNotNull(DB::table('api_tokens')->first()['last_used_at']);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $tokens = $this->app->make(ApiTokenManager::class);
        [$plain] = $tokens->create($this->makeUser());

        DB::table('api_tokens')->update(['expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        $this->assertNull($tokens->userFor($plain));
    }

    public function testRevoke(): void
    {
        $user = $this->makeUser();
        $tokens = $this->app->make(ApiTokenManager::class);

        [$first] = $tokens->create($user);
        [$second] = $tokens->create($user);

        $this->assertSame(1, $tokens->revoke($first));
        $this->assertNull($tokens->userFor($first));
        $this->assertNotNull($tokens->userFor($second));

        $this->assertSame(1, $tokens->revokeAll($user->id));
        $this->assertNull($tokens->userFor($second));
    }

    // ---------- PasswordBroker ----------

    public function testResetTokenLifecycle(): void
    {
        $broker = $this->app->make(PasswordBroker::class);

        $token = $broker->createToken('saud@test.dev');

        $this->assertSame(64, strlen($token));
        $this->assertTrue($broker->validate('saud@test.dev', $token));
        $this->assertFalse($broker->validate('saud@test.dev', 'wrong'));
        $this->assertFalse($broker->validate('other@test.dev', $token));

        $stored = DB::table('password_reset_tokens')->where('email', 'saud@test.dev')->first();
        $this->assertSame(hash('sha256', $token), $stored['token']);

        $broker->delete('saud@test.dev');
        $this->assertFalse($broker->validate('saud@test.dev', $token));
    }

    public function testResetTokenCannotBeRequestedTwiceWithinAMinute(): void
    {
        $broker = $this->app->make(PasswordBroker::class);

        $first = $broker->createToken('saud@test.dev');

        $this->assertNull($broker->createToken('saud@test.dev'));
        $this->assertTrue($broker->validate('saud@test.dev', $first));
    }

    public function testExpiredResetTokenIsRejectedAndReplaceable(): void
    {
        $broker = $this->app->make(PasswordBroker::class);
        $token = $broker->createToken('saud@test.dev');

        DB::table('password_reset_tokens')->update(['created_at' => date('Y-m-d H:i:s', time() - 2 * 3600)]);

        $this->assertFalse($broker->validate('saud@test.dev', $token));
        $this->assertNotNull($broker->createToken('saud@test.dev'));
    }
}
