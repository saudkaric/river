<?php

declare(strict_types=1);

namespace Tests\Feature;

use InvalidArgumentException;
use LogicException;
use River\Core\Database\DB;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;
use Tests\Support\NestComment;
use Tests\Support\NestPost;
use Tests\Support\NestProfile;
use Tests\Support\NestTag;
use Tests\Support\NestUser;
use Tests\TestCase;

/** DDL commit-uje transakciju u MySQL-u, pa test pravi i briše vlastite tabele (bez rollbacka). */
class NestedRelationsTest extends TestCase
{
    private const TABLES = ['nest_post_tag', 'nest_tags', 'nest_comments', 'nest_posts', 'nest_profiles', 'nest_users'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTables();

        Schema::create('nest_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('nest_profiles', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id');
            $table->string('bio');
            $table->timestamps();
        });

        Schema::create('nest_posts', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id');
            $table->string('title');
            $table->timestamps();
        });

        Schema::create('nest_comments', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('post_id');
            $table->bigInteger('author_id')->nullable();
            $table->string('body');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('nest_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('nest_post_tag', function (Blueprint $table) {
            $table->bigInteger('post_id');
            $table->bigInteger('tag_id');
        });
    }

    protected function tearDown(): void
    {
        $this->dropTables();

        parent::tearDown();
    }

    private function dropTables(): void
    {
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function addUser(string $name): NestUser
    {
        return NestUser::create(['name' => $name]);
    }

    private function addPost(NestUser $user, string $title): NestPost
    {
        return NestPost::create(['user_id' => $user->id, 'title' => $title]);
    }

    private function addComment(NestPost $post, string $body, ?NestUser $author = null): NestComment
    {
        return NestComment::create(['post_id' => $post->id, 'author_id' => $author?->id, 'body' => $body]);
    }

    private function addTag(NestPost $post, string $name): NestTag
    {
        $tag = NestTag::create(['name' => $name]);
        $post->tags()->attach($tag->id);

        return $tag;
    }

    private function names(array $models, string $field = 'title'): array
    {
        $values = array_map(fn($m) => $m->$field, $models);
        sort($values);

        return $values;
    }

    // ---------- nested eager loading ----------

    public function testTwoLevelEagerLoading(): void
    {
        $saud = $this->addUser('Saud');
        $p1 = $this->addPost($saud, 'p1');
        $p2 = $this->addPost($saud, 'p2');
        $this->addComment($p1, 'c1');
        $this->addComment($p1, 'c2');
        $this->addComment($p2, 'c3');

        $loaded = NestUser::with('posts.comments')->find($saud->id);

        $this->assertTrue($loaded->relationLoaded('posts'));
        $this->assertSame(['p1', 'p2'], $this->names($loaded->posts));

        $byTitle = [];
        foreach ($loaded->posts as $post) {
            $this->assertTrue($post->relationLoaded('comments'));
            $byTitle[$post->title] = $this->names($post->comments, 'body');
        }

        $this->assertSame(['c1', 'c2'], $byTitle['p1']);
        $this->assertSame(['c3'], $byTitle['p2']);
    }

    public function testThreeLevelsAcrossMultipleParents(): void
    {
        $saud = $this->addUser('Saud');
        $ana = $this->addUser('Ana');
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'by ana', $ana);
        $this->addComment($post, 'anonymous');

        $users = NestUser::with('posts.comments.author')->get();

        $this->assertCount(2, $users);

        $first = array_values(array_filter($users, fn($u) => $u->name === 'Saud'))[0];
        $comments = $first->posts[0]->comments;
        $byBody = [];

        foreach ($comments as $comment) {
            $this->assertTrue($comment->relationLoaded('author'));
            $byBody[$comment->body] = $comment->author?->name;
        }

        $this->assertSame('Ana', $byBody['by ana']);
        $this->assertNull($byBody['anonymous']);   // belongsTo bez rezultata
    }

    public function testSeveralBranchesAtOnce(): void
    {
        $saud = $this->addUser('Saud');
        NestProfile::create(['user_id' => $saud->id, 'bio' => 'hello']);
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'c1');
        $this->addTag($post, 'php');

        $loaded = NestUser::with('profile', 'posts.comments', 'posts.tags')->find($saud->id);

        $this->assertSame('hello', $loaded->profile->bio);
        $this->assertSame(['c1'], $this->names($loaded->posts[0]->comments, 'body'));
        $this->assertSame(['php'], $this->names($loaded->posts[0]->tags, 'name'));
    }

    public function testNestedThroughBelongsToMany(): void
    {
        $saud = $this->addUser('Saud');
        $post = $this->addPost($saud, 'p1');
        $this->addTag($post, 'php');

        $loaded = NestPost::with('tags', 'author.profile')->find($post->id);

        $this->assertSame(['php'], $this->names($loaded->tags, 'name'));
        $this->assertSame('Saud', $loaded->author->name);
        $this->assertTrue($loaded->author->relationLoaded('profile'));
        $this->assertNull($loaded->author->profile);   // hasOne bez rezultata
    }

    public function testEmptyLevelsDoNotBreak(): void
    {
        $lonely = $this->addUser('Lonely');
        $this->addUser('Also lonely');

        $loaded = NestUser::with('posts.comments.author')->get();

        $this->assertCount(2, $loaded);
        $this->assertSame([], $loaded[0]->posts);
        $this->assertSame($lonely->id, NestUser::with('posts.comments')->find($lonely->id)->id);
    }

    public function testOverlappingPathsAreFine(): void
    {
        $saud = $this->addUser('Saud');
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'c1');

        $loaded = NestUser::with('posts', 'posts.comments', ['posts.comments'])->find($saud->id);

        $this->assertSame(['c1'], $this->names($loaded->posts[0]->comments, 'body'));
    }

    public function testSoftDeletedChildrenAreSkippedOnEveryLevel(): void
    {
        $saud = $this->addUser('Saud');
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'keep');
        $this->addComment($post, 'gone')->delete();

        $loaded = NestUser::with('posts.comments')->find($saud->id);

        $this->assertSame(['keep'], $this->names($loaded->posts[0]->comments, 'body'));
    }

    public function testLoadOnExistingModelSupportsNestedPaths(): void
    {
        $saud = $this->addUser('Saud');
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'c1');

        $fresh = NestUser::find($saud->id);
        $fresh->load('posts.comments');

        $this->assertSame(['c1'], $this->names($fresh->posts[0]->comments, 'body'));
    }

    public function testPaginateEagerLoadsNestedRelations(): void
    {
        $saud = $this->addUser('Saud');
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'c1');

        $page = NestUser::with('posts.comments')->paginate(10, 1);

        $this->assertSame(['c1'], $this->names($page->items()[0]->posts[0]->comments, 'body'));
    }

    public function testUnknownNestedRelationThrows(): void
    {
        $saud = $this->addUser('Saud');
        $this->addPost($saud, 'p1');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Relation [nope] is not defined on ' . NestPost::class);

        NestUser::with('posts.nope')->get();
    }

    public function testUnknownTopLevelRelationStillThrows(): void
    {
        $this->addUser('Saud');

        $this->expectException(InvalidArgumentException::class);

        NestUser::with('nope')->get();
    }

    public function testNestedEagerLoadingUsesOneQueryPerLevel(): void
    {
        $saud = $this->addUser('Saud');
        $ana = $this->addUser('Ana');

        foreach ([$saud, $ana] as $user) {
            for ($i = 1; $i <= 3; $i++) {
                $post = $this->addPost($user, "{$user->name}-{$i}");
                $this->addComment($post, "c-{$user->name}-{$i}");
            }
        }

        $before = $this->countQueries();
        NestUser::with('posts.comments')->get();
        $after = $this->countQueries();

        // users + posts + comments = 3 upita (+1 jer i sam SHOW STATUS ulazi u brojač).
        // Bez eager loadinga bilo bi 1 + 2 + 6 = 9.
        $this->assertGreaterThanOrEqual(3, $after - $before);
        $this->assertLessThanOrEqual(4, $after - $before);
    }

    /** Broji izvršene upite preko MySQL statusa (nezavisno od našeg Connection-a). */
    private function countQueries(): int
    {
        $row = DB::connection()->selectOne("show session status like 'Questions'");

        return (int) array_values($row)[1];
    }

    // ---------- withCount ----------

    public function testWithCountHasMany(): void
    {
        $saud = $this->addUser('Saud');
        $ana = $this->addUser('Ana');
        $this->addUser('Nobody');

        $this->addPost($saud, 'p1');
        $this->addPost($saud, 'p2');
        $this->addPost($ana, 'p3');

        $counts = [];
        foreach (NestUser::withCount('posts')->get() as $user) {
            $counts[$user->name] = $user->posts_count;
        }

        $this->assertSame(['Saud' => 2, 'Ana' => 1, 'Nobody' => 0], $counts);
    }

    public function testWithCountIsIntegerAndPartOfJson(): void
    {
        $saud = $this->addUser('Saud');
        $this->addPost($saud, 'p1');

        $user = NestUser::withCount('posts')->find($saud->id);

        $this->assertSame(1, $user->posts_count);
        $this->assertSame(1, $user->toArray()['posts_count']);
        $this->assertSame(1, json_decode(json_encode($user), true)['posts_count']);
    }

    public function testCountIsNotTreatedAsAChangeAndSaveWorks(): void
    {
        $saud = $this->addUser('Saud');
        $this->addPost($saud, 'p1');

        $user = NestUser::withCount('posts')->find($saud->id);

        $this->assertSame([], $user->getDirty());

        $user->name = 'Renamed';

        $this->assertSame(['name' => 'Renamed'], $user->getDirty());
        $this->assertTrue($user->save());   // ne pokušava upisati posts_count
        $this->assertSame('Renamed', NestUser::find($saud->id)->name);
    }

    public function testWithCountExcludesSoftDeletedRows(): void
    {
        $saud = $this->addUser('Saud');
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'a');
        $this->addComment($post, 'b');
        $this->addComment($post, 'c')->delete();

        $this->assertSame(2, NestPost::withCount('comments')->find($post->id)->comments_count);
    }

    public function testWithCountBelongsToMany(): void
    {
        $saud = $this->addUser('Saud');
        $p1 = $this->addPost($saud, 'p1');
        $p2 = $this->addPost($saud, 'p2');
        $this->addTag($p1, 'php');
        $this->addTag($p1, 'mysql');

        $counts = [];
        foreach (NestPost::withCount('tags')->get() as $post) {
            $counts[$post->title] = $post->tags_count;
        }

        $this->assertSame(['p1' => 2, 'p2' => 0], $counts);
    }

    public function testMultipleCountsAndCombinedWithEagerLoading(): void
    {
        $saud = $this->addUser('Saud');
        $post = $this->addPost($saud, 'p1');
        $this->addComment($post, 'c1');
        $this->addComment($post, 'c2');
        $this->addTag($post, 'php');

        $loaded = NestPost::with('author')->withCount('comments', 'tags')->find($post->id);

        $this->assertSame(2, $loaded->comments_count);
        $this->assertSame(1, $loaded->tags_count);
        $this->assertSame('Saud', $loaded->author->name);
    }

    public function testWithCountWorksWithWhereOrderAndFirst(): void
    {
        $saud = $this->addUser('Saud');
        $ana = $this->addUser('Ana');
        $this->addPost($saud, 'p1');
        $this->addPost($saud, 'p2');
        $this->addPost($ana, 'p3');

        $first = NestUser::where('name', 'Saud')->withCount('posts')->first();

        $this->assertSame(2, $first->posts_count);

        $ordered = NestUser::withCount(['posts'])->orderBy('name')->get();

        $this->assertSame(['Ana', 'Saud'], array_map(fn($u) => $u->name, $ordered));
        $this->assertSame([1, 2], array_map(fn($u) => $u->posts_count, $ordered));
    }

    public function testWithCountOnPaginate(): void
    {
        $saud = $this->addUser('Saud');
        $this->addPost($saud, 'p1');
        $this->addPost($saud, 'p2');

        $page = NestUser::withCount('posts')->paginate(10, 1);

        $this->assertSame(2, $page->items()[0]->posts_count);
    }

    public function testCountAttributeNameIsSnakeCased(): void
    {
        $user = new NestUser();

        $user->setCount('blogPosts', 3);

        $this->assertSame(3, $user->blog_posts_count);
    }

    public function testWithCountOnUnsupportedRelationThrows(): void
    {
        $saud = $this->addUser('Saud');
        $this->addPost($saud, 'p1');

        $this->expectException(LogicException::class);

        NestPost::withCount('author')->get();
    }

    public function testWithCountOnUnknownRelationThrows(): void
    {
        $this->addUser('Saud');

        $this->expectException(InvalidArgumentException::class);

        NestUser::withCount('nope')->get();
    }

    public function testWithCountOnEmptyResultIsFine(): void
    {
        $this->assertSame([], NestUser::withCount('posts')->get());
    }
}
