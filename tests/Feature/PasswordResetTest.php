<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use River\Core\Database\DB;
use River\Core\View\View;
use River\Core\Testing\FakeMailer;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    protected bool $useDatabase = true;

    private FakeMailer $mail;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mail = $this->fakeMail();
    }

    /** @return array{0: string, 1: string} [plain token, email iz linka] */
    private function requestLink(string $email): array
    {
        $this->post('/forgot-password', ['email' => $email])->assertRedirect();

        $mailable = $this->mail->assertSent(ResetPasswordMail::class, $email);
        $parts = parse_url($mailable->viewData['url']);

        parse_str($parts['query'] ?? '', $query);

        return [basename($parts['path']), (string) ($query['email'] ?? '')];
    }

    // ---------- zahtjev za link ----------

    public function testForgotPasswordPageRenders(): void
    {
        $this->get('/forgot-password')->assertOk()->assertSee('Send reset link');
    }

    public function testLinkIsMailedToExistingUser(): void
    {
        $this->makeUser(['email' => 'reset@test.dev', 'name' => 'Reset Me']);

        $this->post('/forgot-password', ['email' => 'reset@test.dev'])
            ->assertRedirect('/forgot-password');

        $this->assertSame(
            'If that email exists, we have sent a reset link.',
            $this->sessionStore()->get('success')
        );

        $this->mail->assertSentCount(1);
        $mailable = $this->mail->assertSent(ResetPasswordMail::class, 'reset@test.dev');

        $this->assertStringStartsWith('https://river.test/reset-password/', $mailable->viewData['url']);
        $this->assertStringContainsString('email=reset%40test.dev', $mailable->viewData['url']);
    }

    public function testResetEmailViewRendersWithLink(): void
    {
        $this->makeUser(['email' => 'view@test.dev']);
        $this->post('/forgot-password', ['email' => 'view@test.dev']);

        $mailable = $this->mail->assertSent(ResetPasswordMail::class, 'view@test.dev');
        $html = $this->app->make(View::class)->render($mailable->viewName, $mailable->viewData);

        $this->assertStringContainsString(e($mailable->viewData['url']), $html);
    }

    public function testUnknownEmailGetsSameResponseAndNoMail(): void
    {
        $this->post('/forgot-password', ['email' => 'nobody@test.dev'])
            ->assertRedirect('/forgot-password');

        $this->assertSame(
            'If that email exists, we have sent a reset link.',
            $this->sessionStore()->get('success')
        );

        $this->mail->assertNothingSent();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function testTokenIsStoredHashed(): void
    {
        $this->makeUser(['email' => 'hash@test.dev']);

        [$token] = $this->requestLink('hash@test.dev');

        $row = DB::table('password_reset_tokens')->where('email', 'hash@test.dev')->first();

        $this->assertNotNull($row);
        $this->assertNotSame($token, $row['token']);
        $this->assertSame(hash('sha256', $token), $row['token']);
    }

    public function testSecondRequestWithinAMinuteSendsNoSecondMail(): void
    {
        $this->makeUser(['email' => 'twice@test.dev']);

        $this->post('/forgot-password', ['email' => 'twice@test.dev']);
        $this->post('/forgot-password', ['email' => 'twice@test.dev']);

        $this->mail->assertSentCount(1);
    }

    public function testForgotPasswordValidatesEmail(): void
    {
        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'not-an-email'])
            ->assertRedirect('/forgot-password');

        $this->assertArrayHasKey('email', $this->sessionStore()->get('errors'));
        $this->mail->assertNothingSent();
    }

    public function testForgotPasswordIsThrottled(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => "nobody{$i}@test.dev"])->assertRedirect();
        }

        $this->post('/forgot-password', ['email' => 'nobody6@test.dev'])->assertStatus(429);
    }

    // ---------- reset forma ----------

    public function testResetFormRendersWithTokenAndEmail(): void
    {
        $this->get('/reset-password/abc123?email=reset%40test.dev')
            ->assertOk()
            ->assertSee('abc123')
            ->assertSee('reset@test.dev');
    }

    // ---------- reset lozinke ----------

    public function testPasswordCanBeResetWithValidToken(): void
    {
        $user = $this->makeUser(['email' => 'ok@test.dev']);

        [$token, $email] = $this->requestLink('ok@test.dev');

        $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => $email,
            'password'              => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ])->assertRedirect('/login');

        $fresh = User::find($user->id);

        $this->assertTrue(password_verify('brand-new-pass', $fresh->password));
        $this->assertFalse(password_verify('password', $fresh->password));
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'ok@test.dev')->count());
        $this->assertStringContainsString('reset', (string) $this->sessionStore()->get('success'));
    }

    public function testNewPasswordWorksForLogin(): void
    {
        $this->makeUser(['email' => 'login@test.dev']);

        [$token, $email] = $this->requestLink('login@test.dev');

        $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => $email,
            'password'              => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $this->post('/login', ['email' => 'login@test.dev', 'password' => 'brand-new-pass'])
            ->assertRedirect('/dashboard');
    }

    public function testTokenCannotBeUsedTwice(): void
    {
        $this->makeUser(['email' => 'once@test.dev']);

        [$token, $email] = $this->requestLink('once@test.dev');

        $payload = [
            'token'                 => $token,
            'email'                 => $email,
            'password'              => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ];

        $this->post('/reset-password', $payload)->assertRedirect('/login');

        $this->from('/reset-password/' . $token)
            ->post('/reset-password', ['password' => 'another-new-pass', 'password_confirmation' => 'another-new-pass'] + $payload)
            ->assertRedirect('/reset-password/' . $token);

        $this->assertArrayHasKey('email', $this->sessionStore()->get('errors'));
    }

    public function testInvalidTokenIsRejectedAndPasswordUnchanged(): void
    {
        $user = $this->makeUser(['email' => 'bad@test.dev']);

        $this->requestLink('bad@test.dev');

        $this->from('/reset-password/wrong')
            ->post('/reset-password', [
                'token'                 => 'wrong-token',
                'email'                 => 'bad@test.dev',
                'password'              => 'brand-new-pass',
                'password_confirmation' => 'brand-new-pass',
            ])->assertRedirect('/reset-password/wrong');

        $this->assertSame(
            ['This password reset link is invalid or has expired.'],
            $this->sessionStore()->get('errors')['email'] ?? null
        );
        $this->assertTrue(password_verify('password', User::find($user->id)->password));
    }

    public function testTokenForAnotherEmailIsRejected(): void
    {
        $this->makeUser(['email' => 'victim@test.dev']);
        $this->makeUser(['email' => 'attacker@test.dev']);

        [$token] = $this->requestLink('attacker@test.dev');

        $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => 'victim@test.dev',
            'password'              => 'hacked-pass-1',
            'password_confirmation' => 'hacked-pass-1',
        ]);

        $this->assertTrue(password_verify('password', User::where('email', 'victim@test.dev')->first()->password));
    }

    public function testExpiredTokenIsRejected(): void
    {
        $user = $this->makeUser(['email' => 'expired@test.dev']);

        [$token, $email] = $this->requestLink('expired@test.dev');

        DB::table('password_reset_tokens')
            ->where('email', 'expired@test.dev')
            ->update(['created_at' => date('Y-m-d H:i:s', time() - 61 * 60)]);

        $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => $email,
            'password'              => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $this->assertArrayHasKey('email', $this->sessionStore()->get('errors'));
        $this->assertTrue(password_verify('password', User::find($user->id)->password));
    }

    public function testResetRequiresConfirmedStrongPassword(): void
    {
        $user = $this->makeUser(['email' => 'weak@test.dev']);

        [$token, $email] = $this->requestLink('weak@test.dev');

        $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => $email,
            'password'              => 'brand-new-pass',
            'password_confirmation' => 'does-not-match',
        ]);

        $this->assertArrayHasKey('password', $this->sessionStore()->get('errors'));

        $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => $email,
            'password'              => 'short',
            'password_confirmation' => 'short',
        ]);

        $this->assertArrayHasKey('password', $this->sessionStore()->get('errors'));
        $this->assertTrue(password_verify('password', User::find($user->id)->password));
    }

    // ---------- flash + old input u view-u ----------

    public function testValidationErrorAndOldInputAreShownOnceAfterRedirect(): void
    {
        $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'not-an-email'])
            ->assertRedirect('/forgot-password');

        // prvi sljedeći request vidi staru vrijednost i grešku
        $this->get('/forgot-password')
            ->assertOk()
            ->assertSee('value="not-an-email"', false)
            ->assertSee('<small style="color:red">', false);

        // drugi sljedeći request ih više ne vidi
        $this->get('/forgot-password')
            ->assertOk()
            ->assertDontSee('not-an-email')
            ->assertDontSee('<small style="color:red">', false);
    }

    public function testSuccessFlashIsShownOnceAfterRedirect(): void
    {
        $this->post('/forgot-password', ['email' => 'nobody@test.dev']);

        $this->get('/forgot-password')->assertSee('If that email exists, we have sent a reset link.');
        $this->get('/forgot-password')->assertDontSee('If that email exists, we have sent a reset link.');
    }
}
