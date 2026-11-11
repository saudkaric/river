<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Database\Connection;
use River\Core\Database\QueryBuilder;

class QueryBuilderTest extends TestCase
{
    private function users(string $driver = 'mysql'): QueryBuilder
    {
        return new QueryBuilder(new Connection(['driver' => $driver]), 'users');
    }

    public function testBasicSelect(): void
    {
        $this->assertSame('select * from `users`', $this->users()->toSql());
    }

    public function testWhereOrderAndLimit(): void
    {
        $sql = $this->users()->where('active', 1)->orderBy('name')->limit(5)->toSql();

        $this->assertSame('select * from `users` where `active` = ? order by `name` asc limit 5', $sql);
    }

    public function testNestedWhereWithOr(): void
    {
        $sql = $this->users()
            ->where('active', 1)
            ->where(fn($q) => $q->where('name', 'like', 'S%')->orWhere('name', 'like', 'A%'))
            ->toSql();

        $this->assertSame('select * from `users` where `active` = ? and (`name` like ? or `name` like ?)', $sql);
    }

    public function testWhereIn(): void
    {
        $this->assertSame('select * from `users` where `id` in (?, ?, ?)', $this->users()->whereIn('id', [1, 2, 3])->toSql());
        $this->assertSame('select * from `users` where 0 = 1', $this->users()->whereIn('id', [])->toSql());
        $this->assertSame('select * from `users` where 1 = 1', $this->users()->whereNotIn('id', [])->toSql());
    }

    public function testNullComparisons(): void
    {
        $this->assertSame('select * from `users` where `deleted_at` is null', $this->users()->where('deleted_at', null)->toSql());
        $this->assertSame('select * from `users` where `deleted_at` is not null', $this->users()->where('deleted_at', '!=', null)->toSql());
        $this->assertSame('select * from `users` where `deleted_at` is not null', $this->users()->whereNotNull('deleted_at')->toSql());
    }

    public function testJoinAndQualifiedColumns(): void
    {
        $sql = $this->users()
            ->join('posts', 'users.id', '=', 'posts.user_id')
            ->select('users.name', 'posts.title')
            ->toSql();

        $this->assertSame(
            'select `users`.`name`, `posts`.`title` from `users` inner join `posts` on `users`.`id` = `posts`.`user_id`',
            $sql
        );
    }

    public function testColumnAlias(): void
    {
        $this->assertSame('select `name` as `n` from `users`', $this->users()->select('name as n')->toSql());
    }

    public function testLimitOffsetAndLatest(): void
    {
        $this->assertSame('select * from `users` limit 10 offset 20', $this->users()->limit(10)->offset(20)->toSql());
        $this->assertSame('select * from `users` order by `id` desc', $this->users()->latest()->toSql());
    }

    public function testSqliteUsesDoubleQuotes(): void
    {
        $this->assertSame('select * from "users" where "id" = ?', $this->users('sqlite')->where('id', 1)->toSql());
    }

    public function testInvalidOperatorIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->users()->where('a', 'drop table', 1);
    }

    public function testInvalidOrderDirectionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->users()->orderBy('name', 'sideways');
    }

    public function testInvalidIdentifierIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->users()->where('name; drop table users', 1)->toSql();
    }
}
