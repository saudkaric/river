<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Database\Schema\Blueprint;
use RuntimeException;

class BlueprintAlterTest extends TestCase
{
    private function alter(string $driver = 'mysql'): Blueprint
    {
        return new Blueprint('users', $driver, alter: true);
    }

    public function testAddColumns(): void
    {
        $table = $this->alter();
        $table->string('phone', 30)->nullable();
        $table->boolean('active')->default(true);

        $this->assertSame([
            'alter table `users` add column `phone` varchar(30) null',
            'alter table `users` add column `active` tinyint(1) not null default 1',
        ], $table->toSql());
    }

    public function testAfterIsMysqlOnly(): void
    {
        $mysql = $this->alter();
        $mysql->string('phone')->nullable()->after('email');

        $sqlite = $this->alter('sqlite');
        $sqlite->string('phone')->nullable()->after('email');

        $this->assertSame(['alter table `users` add column `phone` varchar(255) null after `email`'], $mysql->toSql());
        $this->assertSame(['alter table "users" add column "phone" varchar(255)'], $sqlite->toSql());
    }

    public function testDropColumns(): void
    {
        $table = $this->alter();
        $table->dropColumn('legacy');
        $table->dropColumn(['a', 'b']);

        $this->assertSame([
            'alter table `users` drop column `legacy`',
            'alter table `users` drop column `a`',
            'alter table `users` drop column `b`',
        ], $table->toSql());
    }

    public function testRenameColumn(): void
    {
        $table = $this->alter();
        $table->renameColumn('name', 'full_name');

        $this->assertSame(['alter table `users` rename column `name` to `full_name`'], $table->toSql());
    }

    public function testColumnLevelUniqueAndIndexBecomeNamedIndexes(): void
    {
        $table = $this->alter();
        $table->string('phone')->nullable()->unique();
        $table->string('city')->nullable()->index();

        $sql = $table->toSql();

        $this->assertContains('create unique index `users_phone_unique` on `users` (`phone`)', $sql);
        $this->assertContains('create index `users_city_index` on `users` (`city`)', $sql);
    }

    public function testExplicitCompositeIndexes(): void
    {
        $table = $this->alter();
        $table->index(['city', 'country']);
        $table->unique('slug');
        $table->index('email', 'custom_name');

        $this->assertSame([
            'create index `users_city_country_index` on `users` (`city`, `country`)',
            'create unique index `users_slug_unique` on `users` (`slug`)',
            'create index `custom_name` on `users` (`email`)',
        ], $table->toSql());
    }

    public function testDropIndexAndUnique(): void
    {
        $mysql = $this->alter();
        $mysql->dropIndex(['city', 'country']);
        $mysql->dropUnique(['phone']);
        $mysql->dropIndex('exact_name');

        $this->assertSame([
            'alter table `users` drop index `users_city_country_index`',
            'alter table `users` drop index `users_phone_unique`',
            'alter table `users` drop index `exact_name`',
        ], $mysql->toSql());

        $sqlite = $this->alter('sqlite');
        $sqlite->dropIndex('exact_name');

        $this->assertSame(['drop index "exact_name"'], $sqlite->toSql());
    }

    public function testForeignKeyOnMysqlAndSkippedOnSqlite(): void
    {
        $mysql = $this->alter();
        $mysql->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();

        $this->assertSame([
            'alter table `users` add column `team_id` bigint unsigned null',
            'alter table `users` add foreign key (`team_id`) references `teams` (`id`) on delete cascade',
        ], $mysql->toSql());

        $sqlite = $this->alter('sqlite');
        $sqlite->foreignId('team_id')->nullable()->constrained();

        $this->assertSame(['alter table "users" add column "team_id" integer'], $sqlite->toSql());
    }

    public function testChangeRedefinesColumnOnMysql(): void
    {
        $table = $this->alter();
        $table->string('name', 150)->nullable()->change();

        $this->assertSame(['alter table `users` modify column `name` varchar(150) null'], $table->toSql());
    }

    public function testChangeIsRejectedOnSqlite(): void
    {
        $table = $this->alter('sqlite');
        $table->string('name')->change();

        $this->expectException(RuntimeException::class);

        $table->toSql();
    }

    public function testIdentifiersAreValidated(): void
    {
        $table = $this->alter();
        $table->dropColumn('name`; drop table users; --');

        $this->expectException(InvalidArgumentException::class);

        $table->toSql();
    }

    public function testCreateModeSupportsExplicitIndexes(): void
    {
        $table = new Blueprint('posts', 'mysql');
        $table->id();
        $table->string('slug');
        $table->unique(['slug']);
        $table->index(['id', 'slug']);

        $sql = $table->toSql();

        $this->assertStringStartsWith('create table `posts` (', $sql[0]);
        $this->assertContains('create unique index `posts_slug_unique` on `posts` (`slug`)', $sql);
        $this->assertContains('create index `posts_id_slug_index` on `posts` (`id`, `slug`)', $sql);
    }
}
