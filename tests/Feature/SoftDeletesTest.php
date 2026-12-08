<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Database\DB;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;
use Tests\Support\SoftArticle;
use Tests\Support\SoftAuthor;
use Tests\TestCase;

/** DDL commit-uje transakciju u MySQL-u, pa test pravi i briše vlastite tabele (bez rollbacka). */
class SoftDeletesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->dropTables();

        Schema::create('soft_authors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('soft_articles', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->bigInteger('author_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        $this->dropTables();

        parent::tearDown();
    }

    private function dropTables(): void
    {
        Schema::dropIfExists('soft_articles');
        Schema::dropIfExists('soft_authors');
    }

    private function article(string $title, ?int $authorId = null): SoftArticle
    {
        return SoftArticle::create(['title' => $title, 'author_id' => $authorId]);
    }

    private function titles(array $models): array
    {
        $titles = array_map(fn($m) => $m->title, $models);
        sort($titles);

        return $titles;
    }

    private function rawCount(): int
    {
        return DB::table('soft_articles')->count();
    }

    // ---------- model ----------

    public function testDeleteOnlyMarksTheRow(): void
    {
        $article = $this->article('a');

        $this->assertFalse($article->trashed());
        $this->assertTrue($article->delete());
        $this->assertTrue($article->trashed());

        $this->assertSame(1, $this->rawCount());
        $this->assertNotNull(DB::table('soft_articles')->first()['deleted_at']);
    }

    public function testTrashedRowsAreHiddenByDefault(): void
    {
        $a = $this->article('a');
        $this->article('b');
        $a->delete();

        $this->assertNull(SoftArticle::find($a->id));
        $this->assertSame(['b'], $this->titles(SoftArticle::all()));
        $this->assertSame(1, SoftArticle::query()->count());
        $this->assertSame(['b'], SoftArticle::query()->pluck('title'));
        $this->assertTrue(SoftArticle::query()->exists());
    }

    public function testWithTrashedAndOnlyTrashed(): void
    {
        $a = $this->article('a');
        $this->article('b');
        $a->delete();

        $this->assertSame(['a', 'b'], $this->titles(SoftArticle::withTrashed()->get()));
        $this->assertSame(['a'], $this->titles(SoftArticle::onlyTrashed()->get()));
        $this->assertSame(1, SoftArticle::onlyTrashed()->count());
        $this->assertSame(2, SoftArticle::withTrashed()->count());
        $this->assertSame(['b'], $this->titles(SoftArticle::withTrashed()->withoutTrashed()->get()));

        $found = SoftArticle::withTrashed()->find($a->id);

        $this->assertNotNull($found);
        $this->assertTrue($found->trashed());
    }

    public function testRestore(): void
    {
        $article = $this->article('a');
        $article->delete();

        $this->assertNull(SoftArticle::find($article->id));

        $this->assertTrue($article->restore());

        $this->assertFalse($article->trashed());
        $this->assertNotNull(SoftArticle::find($article->id));
        $this->assertNull(DB::table('soft_articles')->first()['deleted_at']);
    }

    public function testForceDeleteRemovesTheRow(): void
    {
        $article = $this->article('a');

        $this->assertTrue($article->forceDelete());

        $this->assertSame(0, $this->rawCount());
    }

    public function testForceDeleteWorksOnAlreadyTrashedModel(): void
    {
        $article = $this->article('a');
        $article->delete();

        $trashed = SoftArticle::onlyTrashed()->first();
        $trashed->forceDelete();

        $this->assertSame(0, $this->rawCount());
    }

    public function testDeleteOnUnsavedModelDoesNothing(): void
    {
        $this->assertFalse((new SoftArticle(['title' => 'x']))->delete());
        $this->assertFalse((new SoftArticle(['title' => 'x']))->restore());
    }

    public function testRouteBindingSkipsTrashed(): void
    {
        $article = $this->article('a');

        $this->assertNotNull(SoftArticle::resolveRouteBinding($article->id));

        $article->delete();

        $this->assertNull(SoftArticle::resolveRouteBinding($article->id));
    }

    // ---------- query ----------

    public function testQueryDeleteIsSoft(): void
    {
        $this->article('a');
        $this->article('b');

        $affected = SoftArticle::where('title', 'a')->delete();

        $this->assertSame(1, $affected);
        $this->assertSame(2, $this->rawCount());
        $this->assertSame(['b'], $this->titles(SoftArticle::all()));
    }

    public function testQueryForceDeleteIsReal(): void
    {
        $this->article('a');
        $this->article('b');

        SoftArticle::where('title', 'a')->forceDelete();

        $this->assertSame(1, $this->rawCount());
    }

    public function testQueryRestore(): void
    {
        $this->article('a')->delete();
        $this->article('b')->delete();

        $restored = SoftArticle::onlyTrashed()->where('title', 'a')->restore();

        $this->assertSame(1, $restored);
        $this->assertSame(['a'], $this->titles(SoftArticle::all()));
        $this->assertSame(['b'], $this->titles(SoftArticle::onlyTrashed()->get()));
    }

    public function testQueryDeleteDoesNotTouchAlreadyTrashedRows(): void
    {
        $a = $this->article('a');
        $a->delete();
        $stamp = DB::table('soft_articles')->first()['deleted_at'];

        $affected = SoftArticle::where('title', 'a')->delete();

        $this->assertSame(0, $affected);
        $this->assertSame($stamp, DB::table('soft_articles')->first()['deleted_at']);
    }

    public function testOrWhereCannotLeakTrashedRows(): void
    {
        $a = $this->article('a');
        $this->article('b');
        $this->article('c');
        $a->delete();

        $result = SoftArticle::where('title', 'a')->orWhere('title', 'b')->get();

        $this->assertSame(['b'], $this->titles($result));
    }

    public function testPaginateSkipsTrashed(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->article("t{$i}");
        }

        SoftArticle::where('title', 't1')->delete();
        SoftArticle::where('title', 't2')->delete();

        $page = SoftArticle::query()->paginate(10, 1);

        $this->assertSame(3, $page->total());
    }

    // ---------- relacije ----------

    public function testRelationsHideTrashedChildren(): void
    {
        $author = SoftAuthor::create(['name' => 'Author']);
        $keep = $this->article('keep', $author->id);
        $gone = $this->article('gone', $author->id);
        $gone->delete();

        $this->assertSame(['keep'], $this->titles($author->articles));

        $eager = SoftAuthor::with('articles')->find($author->id);

        $this->assertSame(['keep'], $this->titles($eager->articles));
    }

    // ---------- model bez soft deletes ----------

    public function testModelWithoutTraitStillHardDeletes(): void
    {
        $author = SoftAuthor::create(['name' => 'Plain']);

        $author->delete();

        $this->assertSame(0, DB::table('soft_authors')->count());
        $this->assertNull(SoftAuthor::find($author->id));
    }

    public function testQueryDeleteOnModelWithoutTraitIsReal(): void
    {
        SoftAuthor::create(['name' => 'one']);
        SoftAuthor::create(['name' => 'two']);

        SoftAuthor::where('name', 'one')->delete();

        $this->assertSame(1, DB::table('soft_authors')->count());
    }
}
