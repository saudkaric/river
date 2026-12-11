<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use Database\Factories\PostFactory;
use Database\Factories\UserFactory;
use River\Core\Database\Factory;
use River\Core\Database\HasFactory;
use RuntimeException;
use Tests\TestCase;

class FactoryTest extends TestCase
{
    protected bool $useDatabase = true;

    public function testCreateSavesAModelWithFakeData(): void
    {
        $user = User::factory()->create();

        $this->assertInstanceOf(User::class, $user);
        $this->assertNotNull($user->id);
        $this->assertNotEmpty($user->name);
        $this->assertTrue($user->active);
        $this->assertNotNull(User::find($user->id));
        $this->assertTrue(password_verify('password', $user->password));
    }

    public function testMakeDoesNotTouchTheDatabase(): void
    {
        $before = User::count();

        $user = User::factory()->make();

        $this->assertNull($user->id);
        $this->assertSame($before, User::count());
    }

    public function testRawReturnsAttributes(): void
    {
        $raw = User::factory()->raw(['name' => 'Saud']);

        $this->assertSame('Saud', $raw['name']);
        $this->assertArrayHasKey('email', $raw);
    }

    public function testOverridesBeatDefinitionAndGuardedColumnsAreAllowed(): void
    {
        $user = User::factory()->create(['name' => 'Fixed', 'email' => 'fixed@example.test']);

        $this->assertSame('Fixed', $user->name);
        $this->assertSame('fixed@example.test', User::find($user->id)->email);

        $post = Post::factory()->create(['user_id' => $user->id]);   // user_id nije u $fillable
        $this->assertSame($user->id, $post->user_id);
    }

    public function testCountReturnsAnArrayOfDistinctModels(): void
    {
        $users = User::factory()->count(3)->create();

        $this->assertCount(3, $users);
        $this->assertCount(3, array_unique(array_map(fn($u) => $u->email, $users)));
        $this->assertCount(3, array_unique(array_map(fn($u) => $u->id, $users)));
        $this->assertCount(2, User::factory()->count(2)->make());
        $this->assertInstanceOf(User::class, User::factory()->count(1)->create(), 'count(1) vraća model, ne niz');
    }

    public function testStatesAreAppliedInOrderAndDoNotMutateTheFactory(): void
    {
        $base = User::factory();
        $inactive = $base->inactive();
        $named = $inactive->state(['name' => 'Named'])->state(fn(array $a) => ['name' => $a['name'] . '!']);

        $this->assertTrue($base->make()->active);
        $this->assertFalse($inactive->make()->active);
        $this->assertSame('Named!', $named->make()->name);
        $this->assertFalse($named->make()->active);
    }

    public function testSequenceCyclesThroughStates(): void
    {
        $users = User::factory()->sequence(['name' => 'A'], ['name' => 'B'])->count(5)->make();

        $this->assertSame(['A', 'B', 'A', 'B', 'A'], array_map(fn($u) => $u->name, $users));
    }

    public function testNestedFactoryIsCreatedAndLinked(): void
    {
        $before = User::count();

        $post = Post::factory()->create();

        $this->assertSame($before + 1, User::count());
        $this->assertNotNull(User::find($post->user_id));
    }

    public function testNestedFactoryIsSkippedByMake(): void
    {
        $before = User::count();

        $post = Post::factory()->make();

        $this->assertNull($post->user_id);
        $this->assertSame($before, User::count());
    }

    public function testForLinksToAnExistingParent(): void
    {
        $user = User::factory()->create();
        $before = User::count();

        $posts = Post::factory()->for($user)->count(2)->create();

        $this->assertSame($user->id, $posts[0]->user_id);
        $this->assertSame($user->id, $posts[1]->user_id);
        $this->assertSame($before, User::count(), 'nema novih korisnika');
    }

    public function testClosureAttributesSeeTheOtherAttributes(): void
    {
        $user = User::factory()->state(['name' => 'Saud', 'email' => fn(array $a) => strtolower($a['name']) . '@example.test'])->make();

        $this->assertSame('saud@example.test', $user->email);
    }

    public function testModelInstancesBecomeTheirKey(): void
    {
        $user = User::factory()->create();

        $post = Post::factory()->state(['user_id' => $user])->make();

        $this->assertSame($user->id, $post->user_id);
    }

    public function testAfterMakingAndAfterCreatingCallbacks(): void
    {
        $log = [];

        User::factory()
            ->afterMaking(function ($u) use (&$log) { $log[] = 'making:' . ($u->id === null ? 'new' : 'saved'); })
            ->afterCreating(function ($u) use (&$log) { $log[] = 'created:' . ($u->id === null ? 'new' : 'saved'); })
            ->create();

        User::factory()->afterCreating(function () use (&$log) { $log[] = 'nope'; })->make();

        $this->assertSame(['making:new', 'created:saved'], $log);
    }

    public function testFactoryFiresModelEvents(): void
    {
        $seen = 0;
        User::created(function () use (&$seen) { $seen++; });

        User::factory()->count(2)->create();

        $this->assertSame(2, $seen);
    }

    public function testMissingFactoryHasAHelpfulError(): void
    {
        $model = new class extends \River\Core\Database\Model {
            use HasFactory;
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('make:factory');

        $model::factory();
    }

    public function testModelCanChooseItsFactory(): void
    {
        $model = new class extends \River\Core\Database\Model {
            use HasFactory;

            protected static function newFactory(): ?Factory
            {
                return UserFactory::new();
            }
        };

        $this->assertInstanceOf(UserFactory::class, $model::factory());
    }

    public function testFactoryClassIsFoundByConvention(): void
    {
        $this->assertInstanceOf(PostFactory::class, Post::factory());
        $this->assertSame(Post::class, Post::factory()->modelClass());
    }

    public function testForceFillIgnoresFillable(): void
    {
        $user = (new User())->forceFill(['id' => 99, 'name' => 'X']);

        $this->assertSame(99, $user->getKey());
        $this->assertSame('X', $user->name);
    }
}
