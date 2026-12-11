<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Database\Connection;
use River\Core\Database\QueryBuilder;

class QueryBuilderExistsTest extends TestCase
{
    private function table(string $name, string $driver = 'mysql'): QueryBuilder
    {
        return new QueryBuilder(new Connection(['driver' => $driver]), $name);
    }

    public function testWhereColumnComparesTwoColumns(): void
    {
        $sql = $this->table('posts')->whereColumn('posts.user_id', '=', 'users.id')->toSql();

        $this->assertSame('select * from `posts` where `posts`.`user_id` = `users`.`id`', $sql);
    }

    public function testWhereColumnRejectsBadOperatorsAndIdentifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->table('posts')->whereColumn('a', 'like', 'b');
    }

    public function testWhereColumnRejectsInjectionInIdentifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->table('posts')->whereColumn('a', '=', 'b; drop table users')->toSql();
    }

    public function testWhereExistsEmbedsTheSubqueryAndKeepsBindingOrder(): void
    {
        $sub = $this->table('posts')->whereColumn('posts.user_id', '=', 'users.id')->where('posts.title', 'Hot');

        $query = $this->table('users')->where('name', 'Saud')->whereExists($sub)->where('active', 1);

        $this->assertSame(
            'select * from `users` where `name` = ? and exists (select * from `posts` where `posts`.`user_id` = `users`.`id` and `posts`.`title` = ?) and `active` = ?',
            $query->toSql()
        );
    }

    public function testWhereExistsNegated(): void
    {
        $sub = $this->table('posts')->whereColumn('posts.user_id', '=', 'users.id');

        $this->assertSame(
            'select * from `users` where not exists (select * from `posts` where `posts`.`user_id` = `users`.`id`)',
            $this->table('users')->whereExists($sub, true)->toSql()
        );
    }

    public function testGroupWheresParenthesisesExistingConditions(): void
    {
        $sql = $this->table('posts')->where('a', 1)->orWhere('b', 2)->groupWheres()->whereColumn('posts.u', '=', 'users.id')->toSql();

        $this->assertSame('select * from `posts` where (`a` = ? or `b` = ?) and `posts`.`u` = `users`.`id`', $sql);
    }

    public function testGroupWheresOnEmptyQueryIsNoop(): void
    {
        $this->assertSame('select * from `posts`', $this->table('posts')->groupWheres()->toSql());
    }

    public function testSqliteUsesDoubleQuotes(): void
    {
        $sub = $this->table('posts', 'sqlite')->whereColumn('posts.user_id', '=', 'users.id');

        $this->assertSame(
            'select * from "users" where exists (select * from "posts" where "posts"."user_id" = "users"."id")',
            $this->table('users', 'sqlite')->whereExists($sub)->toSql()
        );
    }
}
