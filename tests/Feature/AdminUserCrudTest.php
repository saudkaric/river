<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use River\Core\Database\DB;
use Tests\TestCase;

class AdminUserCrudTest extends TestCase
{
    protected bool $useDatabase = true;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser(['email' => 'admin@test.dev', 'name' => 'Admin']);
    }

    private function signIn(): void
    {
        $this->loginAs($this->admin);
    }

    // ---------- gosti ----------

    public function testGuestsAreSentToLogin(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/users')->assertRedirect('/login');
        $this->get('/admin/users/create')->assertRedirect('/login');
        $this->get('/admin/users/' . $this->admin->id)->assertRedirect('/login');
        $this->get('/admin/users/' . $this->admin->id . '/edit')->assertRedirect('/login');
    }

    public function testGuestCannotStoreUpdateOrDelete(): void
    {
        $user = $this->makeUser(['email' => 'target@test.dev']);

        $this->post('/admin/users', ['name' => 'Hacker', 'email' => 'hacker@test.dev'])->assertRedirect('/login');
        $this->put('/admin/users/' . $user->id, ['name' => 'Changed', 'email' => 'target@test.dev'])->assertRedirect('/login');
        $this->delete('/admin/users/' . $user->id)->assertRedirect('/login');

        $this->assertSame(0, DB::table('users')->where('email', 'hacker@test.dev')->count());
        $this->assertNotSame('Changed', User::find($user->id)->name);
        $this->assertNotNull(User::find($user->id));
    }

    // ---------- index ----------

    public function testAdminHomeIsReachable(): void
    {
        $this->signIn();

        $this->get('/admin')->assertOk()->assertSee('Admin home');
    }

    public function testIndexListsUsers(): void
    {
        $this->signIn();
        $this->makeUser(['name' => 'Listed Person', 'email' => 'listed@test.dev']);

        $this->get('/admin/users')
            ->assertOk()
            ->assertSee('Listed Person')
            ->assertSee('listed@test.dev')
            ->assertSee('admin@test.dev');
    }

    public function testIndexIsPaginated(): void
    {
        $this->signIn();

        for ($i = 1; $i <= 11; $i++) {
            $this->makeUser(['email' => "page{$i}@test.dev"]);
        }

        // 12 korisnika ukupno, 10 po stranici, najnoviji prvi
        $this->get('/admin/users')
            ->assertOk()
            ->assertSee('of 12')
            ->assertSee('page11@test.dev')
            ->assertDontSee('page1@test.dev');

        $this->get('/admin/users?page=2')
            ->assertOk()
            ->assertSee('page1@test.dev')
            ->assertDontSee('page11@test.dev');
    }

    // ---------- create / store ----------

    public function testCreatePageRenders(): void
    {
        $this->signIn();

        $this->get('/admin/users/create')->assertOk()->assertSee('New user');
    }

    public function testStoreCreatesUser(): void
    {
        $this->signIn();

        $this->post('/admin/users', ['name' => 'Created One', 'email' => 'created@test.dev'])
            ->assertRedirect('/admin/users');

        $user = User::where('email', 'created@test.dev')->first();

        $this->assertNotNull($user);
        $this->assertSame('Created One', $user->name);
        $this->assertSame('User created.', $this->sessionStore()->get('success'));

        $this->get('/admin/users')->assertSee('User created.')->assertSee('Created One');
    }

    public function testStoreIgnoresFieldsOutsideTheRules(): void
    {
        $this->signIn();

        $this->post('/admin/users', [
            'name'     => 'Mass Assign',
            'email'    => 'mass@test.dev',
            'password' => 'should-not-be-saved',
            'active'   => '1',
        ]);

        $user = User::where('email', 'mass@test.dev')->first();

        $this->assertNotNull($user);
        $this->assertNull($user->password);
    }

    public function testStoreValidatesInput(): void
    {
        $this->signIn();

        $this->from('/admin/users/create')
            ->post('/admin/users', ['name' => 'A', 'email' => 'not-an-email'])
            ->assertRedirect('/admin/users/create');

        $errors = $this->sessionStore()->get('errors');

        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('email', $errors);
        $this->assertSame(1, DB::table('users')->count());   // samo admin
    }

    public function testStoreRejectsDuplicateEmailWithCustomMessage(): void
    {
        $this->signIn();

        $this->from('/admin/users/create')
            ->post('/admin/users', ['name' => 'Dup', 'email' => 'admin@test.dev'])
            ->assertRedirect('/admin/users/create');

        $this->assertSame(
            ['This email is already registered.'],
            $this->sessionStore()->get('errors')['email'] ?? null
        );
        $this->assertSame(1, DB::table('users')->count());
    }

    public function testStoreRequiresCsrfToken(): void
    {
        $this->signIn();

        $this->call('POST', '/admin/users', ['name' => 'No Token', 'email' => 'notoken@test.dev'])
            ->assertStatus(419);

        $this->assertSame(0, DB::table('users')->where('email', 'notoken@test.dev')->count());
    }

    // ---------- show ----------

    public function testShowReturnsUserWithoutPassword(): void
    {
        $this->signIn();
        $user = $this->makeUser(['email' => 'shown@test.dev']);

        $this->get('/admin/users/' . $user->id)
            ->assertOk()
            ->assertJsonPath('email', 'shown@test.dev')
            ->assertJsonMissing('password');
    }

    public function testShowUnknownUserIs404(): void
    {
        $this->signIn();

        $this->get('/admin/users/999999')->assertStatus(404);
    }

    // ---------- edit / update ----------

    public function testEditPageShowsUser(): void
    {
        $this->signIn();
        $user = $this->makeUser(['name' => 'Edit Me', 'email' => 'editme@test.dev']);

        $this->get('/admin/users/' . $user->id . '/edit')
            ->assertOk()
            ->assertSee('Edit Me')
            ->assertSee('editme@test.dev');
    }

    public function testUpdateChangesUser(): void
    {
        $this->signIn();
        $user = $this->makeUser(['name' => 'Before', 'email' => 'before@test.dev']);

        $this->put('/admin/users/' . $user->id, ['name' => 'After', 'email' => 'after@test.dev'])
            ->assertRedirect('/admin/users');

        $fresh = User::find($user->id);

        $this->assertSame('After', $fresh->name);
        $this->assertSame('after@test.dev', $fresh->email);
        $this->assertSame('User updated.', $this->sessionStore()->get('success'));
    }

    public function testUpdateAllowsKeepingOwnEmail(): void
    {
        $this->signIn();
        $user = $this->makeUser(['name' => 'Same', 'email' => 'same@test.dev']);

        $this->put('/admin/users/' . $user->id, ['name' => 'Renamed', 'email' => 'same@test.dev'])
            ->assertRedirect('/admin/users');

        $this->assertSame('Renamed', User::find($user->id)->name);
    }

    public function testUpdateRejectsEmailOfAnotherUser(): void
    {
        $this->signIn();
        $user = $this->makeUser(['email' => 'mine@test.dev']);

        $this->from('/admin/users/' . $user->id . '/edit')
            ->put('/admin/users/' . $user->id, ['name' => 'Whatever', 'email' => 'admin@test.dev'])
            ->assertRedirect('/admin/users/' . $user->id . '/edit');

        $this->assertArrayHasKey('email', $this->sessionStore()->get('errors'));
        $this->assertSame('mine@test.dev', User::find($user->id)->email);
    }

    public function testUpdateUnknownUserIs404(): void
    {
        $this->signIn();

        $this->put('/admin/users/999999', ['name' => 'Ghost', 'email' => 'ghost@test.dev'])->assertStatus(404);
    }

    // ---------- destroy ----------

    public function testDestroyDeletesUser(): void
    {
        $this->signIn();
        $user = $this->makeUser(['email' => 'gone@test.dev']);

        $this->delete('/admin/users/' . $user->id)->assertRedirect('/admin/users');

        $this->assertNull(User::find($user->id));
        $this->assertSame('User deleted.', $this->sessionStore()->get('success'));
    }

    public function testDestroyUnknownUserIs404(): void
    {
        $this->signIn();

        $this->delete('/admin/users/999999')->assertStatus(404);
    }

    public function testDestroyRequiresCsrfToken(): void
    {
        $this->signIn();
        $user = $this->makeUser(['email' => 'safe@test.dev']);

        $this->call('DELETE', '/admin/users/' . $user->id)->assertStatus(419);

        $this->assertNotNull(User::find($user->id));
    }
}
