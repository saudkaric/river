<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Role;
use App\Models\User;
use InvalidArgumentException;
use River\Core\Exceptions\HttpException;
use Tests\TestCase;

class ModelTest extends TestCase
{
    protected bool $useDatabase = true;

    public function testCreateAndFind(): void
    {
        $user = $this->makeUser(['name' => 'Saud', 'email' => 'saud@test.dev']);

        $this->assertNotNull($user->id);

        $found = User::find($user->id);

        $this->assertSame('Saud', $found->name);
        $this->assertNotNull($found->created_at);
    }

    public function testMassAssignmentIgnoresGuardedFields(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@test.dev', 'password' => 'x', 'id' => 999999]);

        $this->assertNotSame(999999, $user->id);
    }

    public function testUpdateOnlyWritesDirtyColumns(): void
    {
        $user = $this->makeUser(['email' => 'dirty@test.dev']);

        $user->name = 'Changed';
        $this->assertSame(['name' => 'Changed'], $user->getDirty());

        $user->save();

        $this->assertSame([], $user->getDirty());
        $this->assertSame('Changed', User::find($user->id)->name);
        $this->assertSame('dirty@test.dev', User::find($user->id)->email);
    }

    public function testDelete(): void
    {
        $user = $this->makeUser();

        $this->assertTrue($user->delete());
        $this->assertNull(User::find($user->id));
    }

    public function testFindOrFailThrows404(): void
    {
        try {
            User::findOrFail(999999);
            $this->fail('HttpException was not thrown.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->status());
        }
    }

    public function testHiddenAttributesAreNotSerialized(): void
    {
        $user = $this->makeUser();

        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('password', json_decode(json_encode($user), true));
    }

    public function testCastsActiveToBool(): void
    {
        $user = $this->makeUser();

        $this->assertTrue(User::find($user->id)->active);
    }

    public function testQueryHelpers(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $this->makeUser();

        $this->assertSame(3, User::count());
        $this->assertSame(3, User::where('active', 1)->count());
        $this->assertTrue(User::where('email', $a->email)->exists());
        $this->assertFalse(User::where('email', 'nobody@test.dev')->exists());
        $this->assertSame([$a->email, $b->email], User::whereIn('id', [$a->id, $b->id])->orderBy('id')->pluck('email'));
        $this->assertSame($a->id, User::where('email', $a->email)->first()->id);
    }

    public function testHasManyCreateSetsForeignKey(): void
    {
        $user = $this->makeUser();

        $post = $user->posts()->create(['title' => 'First', 'body' => 'Hello']);

        $this->assertSame($user->id, $post->user_id);
        $this->assertCount(1, $user->posts);
        $this->assertSame('First', $user->posts[0]->title);
    }

    public function testBelongsTo(): void
    {
        $user = $this->makeUser();
        $post = $user->posts()->create(['title' => 'First']);

        $this->assertSame($user->id, Post::find($post->id)->user->id);
    }

    public function testEagerLoading(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $a->posts()->create(['title' => 'One']);
        $a->posts()->create(['title' => 'Two']);

        $users = User::with('posts', 'roles')->orderBy('id')->get();

        $this->assertTrue($users[0]->relationLoaded('posts'));
        $this->assertCount(2, $users[0]->posts);
        $this->assertCount(0, $users[1]->posts);
        $this->assertSame([], $users[1]->roles);
        $this->assertArrayHasKey('posts', $users[0]->toArray());
    }

    public function testLoadOnExistingInstance(): void
    {
        $user = $this->makeUser();
        $user->posts()->create(['title' => 'One']);

        $this->assertFalse($user->relationLoaded('posts'));

        $user->load('posts');

        $this->assertTrue($user->relationLoaded('posts'));
        $this->assertCount(1, $user->posts);
    }

    public function testUnknownRelationThrows(): void
    {
        $this->makeUser();

        $this->expectException(InvalidArgumentException::class);

        User::with('nope')->get();
    }

    public function testBelongsToManyAttachSyncDetach(): void
    {
        $user = $this->makeUser();
        $admin = Role::create(['name' => 'admin']);
        $editor = Role::create(['name' => 'editor']);

        $user->roles()->attach($admin->id);
        $this->assertCount(1, $user->roles()->getResults());

        $user->roles()->sync([$admin->id, $editor->id]);
        $this->assertCount(2, $user->roles()->getResults());

        $user->roles()->sync([$editor->id]);
        $roles = $user->roles()->getResults();
        $this->assertCount(1, $roles);
        $this->assertSame('editor', $roles[0]->name);

        $user->roles()->detach();
        $this->assertCount(0, $user->roles()->getResults());
    }

    public function testPaginate(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->makeUser();
        }

        $page = User::latest()->paginate(10, 3);

        $this->assertSame(25, $page->total());
        $this->assertSame(3, $page->lastPage());
        $this->assertCount(5, $page->items());
        $this->assertContainsOnlyInstancesOf(User::class, $page->items());
    }
}
