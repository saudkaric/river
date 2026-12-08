<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\UserRegistered;
use App\Mail\WelcomeMail;
use App\Models\User;
use River\Core\Database\DB;
use RuntimeException;
use Tests\Support\FakeMailer;
use Tests\TestCase;

class WebAuthTest extends TestCase
{
    protected bool $useDatabase = true;

    private FakeMailer $mail;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mail = $this->fakeMail();
    }

    // ---------- gosti ----------

    public function testGuestIsRedirectedToLoginFromProtectedPage(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function testLoginAndRegisterPagesRenderWithCsrfField(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="_token"', false);
        $this->get('/register')->assertOk()->assertSee('name="_token"', false);
    }

    public function testPostWithoutCsrfTokenIsRejected(): void
    {
        $this->makeUser(['email' => 'csrf@test.dev']);

        $this->call('POST', '/login', ['email' => 'csrf@test.dev', 'password' => 'password'])
            ->assertStatus(419);

        $this->assertFalse(auth()->check());
    }

    public function testPostWithWrongCsrfTokenIsRejected(): void
    {
        $this->call('POST', '/login', ['_token' => 'wrong', 'email' => 'a@test.dev', 'password' => 'x'])
            ->assertStatus(419);
    }

    // ---------- login ----------

    public function testLoginWithValidCredentials(): void
    {
        $user = $this->makeUser(['email' => 'login@test.dev']);

        $this->post('/login', ['email' => 'login@test.dev', 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertEquals($user->id, $this->sessionStore()->get('_auth_id'));
        $this->get('/dashboard')->assertOk();
    }

    public function testCsrfTokenKeepsWorkingAfterLogin(): void
    {
        $this->makeUser(['email' => 'token@test.dev']);

        $this->post('/login', ['email' => 'token@test.dev', 'password' => 'password'])->assertRedirect();

        // forma nakon logina i dalje radi sa tokenom iz sesije
        $this->post('/logout')->assertRedirect('/login');
    }

    public function testLoginWithWrongPasswordRedirectsBackWithErrors(): void
    {
        $this->makeUser(['email' => 'wrong@test.dev']);

        $this->from('/login')
            ->post('/login', ['email' => 'wrong@test.dev', 'password' => 'nope'])
            ->assertRedirect('/login');

        $this->assertSame(
            ['These credentials do not match our records.'],
            $this->sessionStore()->get('errors')['email'] ?? null
        );

        $this->assertFalse(auth()->check());
    }

    public function testFailedLoginDoesNotFlashPasswordBack(): void
    {
        $this->makeUser(['email' => 'old@test.dev']);

        $this->from('/login')->post('/login', ['email' => 'old@test.dev', 'password' => 'nope']);

        $old = $this->sessionStore()->get('_old_input');

        $this->assertSame('old@test.dev', $old['email'] ?? null);
        $this->assertArrayNotHasKey('password', $old);
        $this->assertArrayNotHasKey('_token', $old);
    }

    public function testLoginValidatesInput(): void
    {
        $this->from('/login')
            ->post('/login', [])
            ->assertRedirect('/login');

        $errors = $this->sessionStore()->get('errors');

        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
    }

    public function testIntendedUrlIsHonouredAfterLogin(): void
    {
        $this->makeUser(['email' => 'intended@test.dev']);

        $this->get('/admin/users')->assertRedirect('/login');

        $this->post('/login', ['email' => 'intended@test.dev', 'password' => 'password'])
            ->assertRedirect('/admin/users');
    }

    public function testLoginLocksOutAfterFiveFailures(): void
    {
        $this->makeUser(['email' => 'lock@test.dev']);

        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', ['email' => 'lock@test.dev', 'password' => 'wrong']);
        }

        // čak ni ispravna lozinka ne prolazi dok traje zaključavanje
        $this->from('/login')
            ->post('/login', ['email' => 'lock@test.dev', 'password' => 'password'])
            ->assertRedirect('/login');

        $this->assertStringContainsString(
            'Too many login attempts',
            $this->sessionStore()->get('errors')['email'][0] ?? ''
        );
        $this->assertFalse(auth()->check());
    }

    public function testAuthenticatedUserIsRedirectedAwayFromGuestPages(): void
    {
        $this->loginAs($this->makeUser());

        $this->get('/login')->assertRedirect('/dashboard');
        $this->get('/register')->assertRedirect('/dashboard');
        $this->get('/forgot-password')->assertRedirect('/dashboard');
    }

    // ---------- registracija ----------

    public function testRegistration(): void
    {
        $this->post('/register', [
            'name'                  => 'New Person',
            'email'                 => 'new@test.dev',
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/dashboard');

        $user = User::where('email', 'new@test.dev')->first();

        $this->assertNotNull($user);
        $this->assertSame('New Person', $user->name);
        $this->assertNotSame('secret-pass-1', $user->password);
        $this->assertTrue(password_verify('secret-pass-1', $user->password));

        // odmah je prijavljen
        $this->assertEquals($user->id, $this->sessionStore()->get('_auth_id'));
        $this->get('/dashboard')->assertOk();
    }

    public function testRegistrationSendsWelcomeMail(): void
    {
        $this->post('/register', [
            'name'                  => 'Mail Person',
            'email'                 => 'welcome@test.dev',
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/dashboard');

        $this->mail->assertSent(WelcomeMail::class, 'welcome@test.dev');
    }

    public function testRegistrationDispatchesUserRegisteredEvent(): void
    {
        $events = $this->fakeEvents([UserRegistered::class]);

        $this->post('/register', [
            'name'                  => 'Event Person',
            'email'                 => 'event@test.dev',
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/dashboard');

        $events->assertDispatched(UserRegistered::class, fn(UserRegistered $e) => $e->user->email === 'event@test.dev');
        $this->assertSame([], $this->mail->sent);   // listener se nije izvršio
    }

    public function testRegistrationSurvivesMailerFailure(): void
    {
        $this->mail->failWith = new RuntimeException('smtp down');

        $this->post('/register', [
            'name'                  => 'Resilient',
            'email'                 => 'resilient@test.dev',
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/dashboard');

        $this->assertNotNull(User::where('email', 'resilient@test.dev')->first());
    }

    public function testFailedRegistrationSendsNoMail(): void
    {
        $this->post('/register', [
            'name'                  => 'Bad',
            'email'                 => 'not-an-email',
            'password'              => 'x',
            'password_confirmation' => 'y',
        ]);

        $this->assertSame([], $this->mail->sent);
    }

    public function testRegistrationRejectsDuplicateEmail(): void
    {
        $this->makeUser(['email' => 'taken@test.dev']);

        $this->from('/register')->post('/register', [
            'name'                  => 'Someone',
            'email'                 => 'taken@test.dev',
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect('/register');

        $this->assertArrayHasKey('email', $this->sessionStore()->get('errors'));
        $this->assertSame(1, DB::table('users')->where('email', 'taken@test.dev')->count());
    }

    public function testRegistrationRequiresMatchingConfirmation(): void
    {
        $this->from('/register')->post('/register', [
            'name'                  => 'Someone',
            'email'                 => 'mismatch@test.dev',
            'password'              => 'secret-pass-1',
            'password_confirmation' => 'different-pass',
        ])->assertRedirect('/register');

        $this->assertArrayHasKey('password', $this->sessionStore()->get('errors'));
        $this->assertNull(User::where('email', 'mismatch@test.dev')->first());
    }

    public function testRegistrationRejectsShortPasswordAndBadEmail(): void
    {
        $this->from('/register')->post('/register', [
            'name'                  => 'Someone',
            'email'                 => 'not-an-email',
            'password'              => 'short',
            'password_confirmation' => 'short',
        ]);

        $errors = $this->sessionStore()->get('errors');

        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
    }

    // ---------- logout ----------

    public function testLogout(): void
    {
        $this->loginAs($this->makeUser());

        $this->get('/dashboard')->assertOk();

        $this->post('/logout')->assertRedirect('/login');

        $this->assertFalse($this->sessionStore()->has('_auth_id'));
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function testLogoutRequiresCsrfToken(): void
    {
        $this->loginAs($this->makeUser());

        $this->call('POST', '/logout')->assertStatus(419);

        $this->get('/dashboard')->assertOk();   // i dalje prijavljen
    }

    public function testGuestCannotLogout(): void
    {
        $this->post('/logout')->assertRedirect('/login');
    }

    public function testLogoutFlashesSuccessMessage(): void
    {
        $this->loginAs($this->makeUser());

        $this->post('/logout');

        $this->assertSame('You have been logged out.', $this->sessionStore()->get('success'));
    }
}
