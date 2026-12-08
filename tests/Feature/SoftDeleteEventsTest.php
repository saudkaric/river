<?php

declare(strict_types=1);

namespace Tests\Feature;

use River\Core\Database\DB;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;
use Tests\Support\SoftArticle;
use Tests\TestCase;

class SoftDeleteEventsObserver
{
    public static array $calls = [];

    public function deleted(SoftArticle $article): void  { self::$calls[] = 'deleted:' . ($article->trashed() ? 'trashed' : 'live'); }
    public function restored(SoftArticle $article): void { self::$calls[] = 'restored:' . ($article->trashed() ? 'trashed' : 'live'); }
}

/** DDL commit-uje transakciju u MySQL-u, pa test pravi i briše vlastitu tabelu (bez rollbacka). */
class SoftDeleteEventsTest extends TestCase
{
    /** @var string[] */
    private array $log = [];

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('soft_articles');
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
        Schema::dropIfExists('soft_articles');

        parent::tearDown();
    }

    private function recordAll(): void
    {
        foreach (['saving', 'saved', 'creating', 'created', 'updating', 'updated', 'deleting', 'deleted', 'restoring', 'restored'] as $event) {
            SoftArticle::registerModelEvent($event, function () use ($event) {
                $this->log[] = $event;
            });
        }
    }

    private function article(string $title = 'a'): SoftArticle
    {
        return SoftArticle::create(['title' => $title]);
    }

    public function testSoftDeleteFiresOnlyDeleteEvents(): void
    {
        $article = $this->article();
        $this->recordAll();

        $article->delete();

        $this->assertSame(['deleting', 'deleted'], $this->log);
        $this->assertTrue($article->trashed());
    }

    public function testRestoreFiresRestoreEvents(): void
    {
        $article = $this->article();
        $article->delete();
        $this->recordAll();

        $article->restore();

        $this->assertSame(['restoring', 'restored'], $this->log);
        $this->assertFalse($article->trashed());
    }

    public function testForceDeleteFiresDeleteEvents(): void
    {
        $article = $this->article();
        $this->recordAll();

        $article->forceDelete();

        $this->assertSame(['deleting', 'deleted'], $this->log);
        $this->assertSame(0, DB::table('soft_articles')->count());
    }

    public function testDeletingReturningFalseKeepsArticleLive(): void
    {
        $article = $this->article();
        SoftArticle::deleting(fn() => false);

        $this->assertFalse($article->delete());
        $this->assertFalse($article->trashed());
        $this->assertNotNull(SoftArticle::find($article->id));
    }

    public function testRestoringReturningFalseKeepsArticleTrashed(): void
    {
        $article = $this->article();
        $article->delete();
        SoftArticle::restoring(fn() => false);

        $this->assertFalse($article->restore());
        $this->assertTrue($article->trashed());
        $this->assertNull(SoftArticle::find($article->id));
    }

    public function testDeletedListenerAlreadySeesTrashedState(): void
    {
        $seen = null;
        SoftArticle::deleted(function (SoftArticle $article) use (&$seen) {
            $seen = [$article->trashed(), SoftArticle::find($article->id)];
        });

        $this->article()->delete();

        $this->assertTrue($seen[0]);
        $this->assertNull($seen[1]);
    }

    public function testObserverGetsDeletedAndRestored(): void
    {
        SoftDeleteEventsObserver::$calls = [];
        SoftArticle::observe(new SoftDeleteEventsObserver());

        $article = $this->article();
        $article->delete();
        $article->restore();

        $this->assertSame(['deleted:trashed', 'restored:live'], SoftDeleteEventsObserver::$calls);
    }

    public function testSoftDeleteDoesNotPersistOtherUnsavedChanges(): void
    {
        $article = $this->article('original');
        $article->title = 'unsaved edit';

        $article->delete();

        $this->assertSame('original', DB::table('soft_articles')->first()['title']);
        $this->assertSame(['title' => 'unsaved edit'], $article->getDirty());
    }

    public function testSoftDeleteBumpsUpdatedAt(): void
    {
        $article = $this->article();
        DB::table('soft_articles')->where('id', $article->id)->update(['updated_at' => '2000-01-01 00:00:00']);

        $article->delete();

        $this->assertNotSame('2000-01-01 00:00:00', DB::table('soft_articles')->first()['updated_at']);
    }

    public function testBulkQueryDeleteDoesNotFireModelEvents(): void
    {
        $this->article();
        $this->recordAll();

        SoftArticle::where('title', 'a')->delete();

        $this->assertSame([], $this->log);
    }
}
