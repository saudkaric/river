<?php

declare(strict_types=1);

namespace Tests\Feature;

use InvalidArgumentException;
use LogicException;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;
use Tests\Support\NestComment;
use Tests\Support\NestPost;
use Tests\Support\NestSelfUser;
use Tests\Support\NestTag;
use Tests\Support\NestUser;
use Tests\TestCase;

/** DDL commit-uje transakciju u MySQL-u, pa test pravi i briše vlastite tabele (bez rollbacka). */
class WhereHasTest extends TestCase
{
    private const TABLES = ['nest_post_tag', 'nest_tags', 'nest_comments', 'nest_posts', 'nest_users'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTables();

        Schema::create('nest_users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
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

    private function addTag(NestPost $post, string $name): void
    {
        $post->tags()->attach(NestTag::create(['name' => $name])->id);
    }

    private function names(array $models, string $field = 'name'): array
    {
        $values = array_map(fn($m) => $m->$field, $models);
        sort($values);

        return $values;
    }

    // ---------- has / doesntHave ----------

    public function testHasAndDoesntHaveForHasMany(): void
    {
        $this->addPost($this->addUser('Ana'), 'P1');
        $this->addUser('Bob');

        $this->assertSame(['Ana'], $this->names(NestUser::has('posts')->get()));
        $this->assertSame(['Bob'], $this->names(NestUser::doesntHave('posts')->get()));
    }

    public function testHasForBelongsTo(): void
    {
        $ana = $this->addUser('Ana');
        $post = $this->addPost($ana, 'P1');
        $this->addComment($post, 'by ana', $ana);
        $this->addComment($post, 'anonymous');

        $this->assertSame(['by ana'], $this->names(NestComment::has('author')->get(), 'body'));
        $this->assertSame(['anonymous'], $this->names(NestComment::doesntHave('author')->get(), 'body'));
    }

    public function testHasForBelongsToMany(): void
    {
        $ana = $this->addUser('Ana');
        $tagged = $this->addPost($ana, 'Tagged');
        $this->addPost($ana, 'Plain');
        $this->addTag($tagged, 'php');

        $this->assertSame(['Tagged'], $this->names(NestPost::has('tags')->get(), 'title'));
        $this->assertSame(['Plain'], $this->names(NestPost::doesntHave('tags')->get(), 'title'));
    }

    // ---------- whereHas ----------

    public function testWhereHasWithCondition(): void
    {
        $ana = $this->addUser('Ana');
        $bob = $this->addUser('Bob');
        $this->addPost($ana, 'Hot take');
        $this->addPost($bob, 'Boring');

        $found = NestUser::whereHas('posts', fn($q) => $q->where('title', 'Hot take'))->get();

        $this->assertSame(['Ana'], $this->names($found));
        $this->assertSame(['Bob'], $this->names(NestUser::whereDoesntHave('posts', fn($q) => $q->where('title', 'Hot take'))->get()));
    }

    public function testOrWhereInsideTheCallbackDoesNotBreakTheCorrelation(): void
    {
        $ana = $this->addUser('Ana');
        $bob = $this->addUser('Bob');
        $cid = $this->addUser('Cid');
        $this->addPost($ana, 'Hot');
        $this->addPost($bob, 'Cold');
        $this->addPost($cid, 'Lukewarm');

        $found = NestUser::whereHas('posts', fn($q) => $q->where('title', 'Hot')->orWhere('title', 'Cold'))->get();

        $this->assertSame(['Ana', 'Bob'], $this->names($found), 'Cid ne smije proći zbog tuđih postova');
    }

    public function testWhereHasOnBelongsToMany(): void
    {
        $ana = $this->addUser('Ana');
        $php = $this->addPost($ana, 'About PHP');
        $go = $this->addPost($ana, 'About Go');
        $this->addTag($php, 'php');
        $this->addTag($go, 'go');

        $found = NestPost::whereHas('tags', fn($q) => $q->where('name', 'php'))->get();

        $this->assertSame(['About PHP'], $this->names($found, 'title'));
    }

    public function testRelatedSoftDeletedRowsDoNotCount(): void
    {
        $ana = $this->addUser('Ana');
        $post = $this->addPost($ana, 'P1');
        $comment = $this->addComment($post, 'will go');
        $comment->delete();

        $this->assertSame(['P1'], $this->names(NestPost::doesntHave('comments')->get(), 'title'));
        $this->assertSame([], NestPost::has('comments')->get());
        $this->assertSame(['P1'], $this->names(NestPost::whereHas('comments', fn($q) => $q->withTrashed())->get(), 'title'));
    }

    public function testCombinesWithOtherConditionsAndKeepsBindingOrder(): void
    {
        $ana = $this->addUser('Ana');
        $bob = $this->addUser('Bob');
        $this->addPost($ana, 'Hot');
        $this->addPost($bob, 'Hot');

        $found = NestUser::whereHas('posts', fn($q) => $q->where('title', 'Hot'))->where('name', 'Bob')->get();

        $this->assertSame(['Bob'], $this->names($found));
    }

    public function testWorksWithCountPaginateFirstAndExists(): void
    {
        $ana = $this->addUser('Ana');
        $this->addUser('Bob');
        $this->addPost($ana, 'P1');
        $this->addPost($ana, 'P2');

        $this->assertSame(1, NestUser::has('posts')->count());
        $this->assertTrue(NestUser::has('posts')->exists());
        $this->assertSame('Ana', NestUser::has('posts')->first()->name);
        $this->assertSame(1, NestUser::has('posts')->paginate(10)->total());
    }

    public function testSeveralRelationsAreAndedTogether(): void
    {
        $ana = $this->addUser('Ana');
        $bob = $this->addUser('Bob');
        $this->addPost($ana, 'P1');
        $this->addPost($bob, 'P2');

        $this->assertSame(
            [],
            NestPost::has('author')->has('comments')->get(),
            'oba uslova moraju važiti'
        );

        $this->addComment(NestPost::where('title', 'P1')->first(), 'c');

        $this->assertSame(['P1'], $this->names(NestPost::has('author')->has('comments')->get(), 'title'));
    }

    // ---------- greške ----------

    public function testUnknownRelationThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Relation [nope]');

        NestUser::has('nope')->get();
    }

    public function testRelationToTheSameTableIsRejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('same table');

        NestSelfUser::has('friends')->get();
    }
}
