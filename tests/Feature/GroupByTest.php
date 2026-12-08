<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Post;
use InvalidArgumentException;
use LogicException;
use River\Core\Database\DB;
use Tests\TestCase;

class GroupByTest extends TestCase
{
    protected bool $useDatabase = true;

    private int $a;
    private int $b;
    private int $c;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->makeUser(['name' => 'A'])->id;
        $this->b = $this->makeUser(['name' => 'B'])->id;
        $this->c = $this->makeUser(['name' => 'C'])->id;   // bez postova

        foreach ([[$this->a, 'p1'], [$this->a, 'p2'], [$this->a, 'p3'], [$this->b, 'x1']] as [$user, $title]) {
            DB::table('posts')->insert([
                'user_id' => $user, 'title' => $title, 'body' => null,
                'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }

    private function counts()
    {
        return DB::table('posts')->select('user_id', 'count(*) as posts_count')->groupBy('user_id');
    }

    /** @return array<int, int> user_id => broj postova */
    private function asMap(array $rows): array
    {
        $map = [];

        foreach ($rows as $row) {
            $map[(int) $row['user_id']] = (int) $row['posts_count'];
        }

        ksort($map);

        return $map;
    }

    public function testGroupByWithCountAlias(): void
    {
        $rows = $this->counts()->orderBy('posts_count', 'desc')->get();

        $this->assertSame([$this->a => 3, $this->b => 1], $this->asMap($rows));
        $this->assertSame($this->a, (int) $rows[0]['user_id'], 'poredano po aliasu');
    }

    public function testHavingWithThreeAndTwoArguments(): void
    {
        $this->assertSame([$this->a => 3], $this->asMap($this->counts()->having('posts_count', '>', 1)->get()));
        $this->assertSame([$this->b => 1], $this->asMap($this->counts()->having('posts_count', 1)->get()));
    }

    public function testHavingCanUseAnAggregateExpression(): void
    {
        $rows = $this->counts()->having('count(*)', '>=', 3)->get();

        $this->assertSame([$this->a => 3], $this->asMap($rows));
    }

    public function testOrHaving(): void
    {
        $rows = $this->counts()->having('posts_count', '>', 2)->orHaving('posts_count', 1)->get();

        $this->assertSame([$this->a => 3, $this->b => 1], $this->asMap($rows));
    }

    public function testBindingsOfWhereComeBeforeBindingsOfHaving(): void
    {
        $rows = $this->counts()->where('title', 'like', 'p%')->having('posts_count', '>', 2)->get();

        $this->assertSame([$this->a => 3], $this->asMap($rows));
        $this->assertSame([], $this->counts()->where('title', 'like', 'x%')->having('posts_count', '>', 2)->get());
    }

    public function testAggregateFunctionsInSelect(): void
    {
        $row = DB::table('posts')
            ->select('user_id', 'min(id) as first_id', 'max(id) as last_id', 'sum(id) as total', 'avg(id) as mean')
            ->where('user_id', $this->a)
            ->groupBy('user_id')
            ->first();

        $this->assertGreaterThan((int) $row['first_id'], (int) $row['last_id']);
        $this->assertGreaterThan(0, (float) $row['total']);
        $this->assertGreaterThan(0, (float) $row['mean']);
    }

    public function testCountCountsGroupsNotRows(): void
    {
        $this->assertSame(2, $this->counts()->count());
        $this->assertSame(1, $this->counts()->having('posts_count', '>', 1)->count());
        $this->assertSame(2, DB::table('posts')->groupBy('user_id')->count(), 'bez select-a koristi kolone iz groupBy');
        $this->assertSame(4, DB::table('posts')->count(), 'bez groupBy-a broji redove kao prije');
    }

    public function testCountDoesNotChangeTheBuilder(): void
    {
        $query = $this->counts();

        $this->assertSame(2, $query->count());
        $this->assertSame(2, $query->count());
        $this->assertCount(2, $query->get());
    }

    public function testExistsAndPaginateRespectGroups(): void
    {
        $this->assertTrue($this->counts()->having('posts_count', '>', 2)->exists());
        $this->assertFalse($this->counts()->having('posts_count', '>', 5)->exists());

        $page = $this->counts()->orderBy('user_id')->paginate(1, 2);

        $this->assertSame(2, $page->total());
        $this->assertCount(1, $page->items());
        $this->assertSame($this->b, (int) $page->items()[0]['user_id']);
    }

    public function testOtherAggregatesCannotBeCombinedWithGroups(): void
    {
        $this->expectException(LogicException::class);

        DB::table('posts')->groupBy('user_id')->sum('id');
    }

    public function testToSqlContainsGroupAndHaving(): void
    {
        $sql = strtolower($this->counts()->having('posts_count', '>', 1)->toSql());

        $this->assertStringContainsString(' group by ', $sql);
        $this->assertStringContainsString(' having ', $sql);
        $this->assertLessThan(strpos($sql, ' having '), strpos($sql, ' group by '));
    }

    // ---------- zaštita identifikatora ----------

    public function testInvalidIdentifiersAreRejected(): void
    {
        $bad = [
            fn() => DB::table('posts')->select('count(1); drop table posts) as n')->get(),
            fn() => DB::table('posts')->select('evil(id) as n')->get(),
            fn() => DB::table('posts')->groupBy('user_id; drop table posts')->get(),
            fn() => DB::table('posts')->groupBy('user_id')->having('x; drop', '>', 1)->get(),
            fn() => DB::table('posts')->groupBy('user_id')->having('count(*)', '; drop', 1)->get(),
        ];

        foreach ($bad as $i => $query) {
            try {
                $query();
                $this->fail("Query #$i should have been rejected");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function testHavingDoesNotAcceptNull(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->counts()->having('posts_count', '=', null);
    }

    // ---------- Model ----------

    public function testModelQueryChainsGroupByAndHaving(): void
    {
        $posts = Post::select('user_id', 'count(*) as n')->groupBy('user_id')->having('n', '>', 1)->get();

        $this->assertCount(1, $posts);
        $this->assertSame($this->a, (int) $posts[0]->user_id);
        $this->assertSame(3, (int) $posts[0]->n);
    }

    public function testModelQueryCountAndToBase(): void
    {
        $this->assertSame(2, Post::groupBy('user_id')->count());

        $rows = Post::query()->toBase()->select('user_id', 'count(*) as posts_count')->groupBy('user_id')->get();

        $this->assertSame([$this->a => 3, $this->b => 1], $this->asMap($rows), 'toBase() vraća sirove redove, ne modele');
    }
}
