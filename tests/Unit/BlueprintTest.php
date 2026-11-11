<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Database\Schema\Blueprint;

class BlueprintTest extends TestCase
{
    public function testMysqlTable(): void
    {
        $table = new Blueprint('posts', 'mysql');
        $table->id();
        $table->string('title', 100);
        $table->text('body')->nullable();
        $table->boolean('published')->default(false);
        $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        $table->string('slug')->unique();
        $table->decimal('price', 10, 2)->default(0);
        $table->timestamps();

        $sql = $table->toSql();

        $this->assertCount(1, $sql);
        $this->assertStringStartsWith('create table `posts` (', $sql[0]);
        $this->assertStringContainsString('`id` bigint unsigned not null auto_increment primary key', $sql[0]);
        $this->assertStringContainsString('`title` varchar(100) not null', $sql[0]);
        $this->assertStringContainsString('`body` text null', $sql[0]);
        $this->assertStringContainsString('`published` tinyint(1) not null default 0', $sql[0]);
        $this->assertStringContainsString('`slug` varchar(255) not null', $sql[0]);
        $this->assertStringContainsString('`price` decimal(10, 2) not null default 0', $sql[0]);
        $this->assertStringContainsString('`created_at` timestamp null', $sql[0]);
        $this->assertStringContainsString('unique (`slug`)', $sql[0]);
        $this->assertStringContainsString('foreign key (`user_id`) references `users` (`id`) on delete cascade', $sql[0]);
    }

    public function testSqliteTable(): void
    {
        $table = new Blueprint('items', 'sqlite');
        $table->id();
        $table->string('name', 50);
        $table->boolean('ok')->default(true);

        $sql = $table->toSql()[0];

        $this->assertStringContainsString('"id" integer primary key autoincrement', $sql);
        $this->assertStringContainsString('"name" varchar(50) not null', $sql);
        $this->assertStringContainsString('"ok" integer not null default 1', $sql);
    }

    public function testIndexProducesSeparateStatement(): void
    {
        $table = new Blueprint('posts', 'mysql');
        $table->string('title')->index();

        $sql = $table->toSql();

        $this->assertCount(2, $sql);
        $this->assertSame('create index `posts_title_index` on `posts` (`title`)', $sql[1]);
    }

    public function testUseCurrentDefault(): void
    {
        $table = new Blueprint('logs', 'mysql');
        $table->timestamp('at')->useCurrent();

        $this->assertStringContainsString('`at` timestamp not null default current_timestamp', $table->toSql()[0]);
    }

    public function testInvalidIdentifiersAreRejected(): void
    {
        $table = new Blueprint('bad name', 'mysql');
        $table->id();

        $this->expectException(InvalidArgumentException::class);

        $table->toSql();
    }

    public function testQuote(): void
    {
        $this->assertSame('`users`', Blueprint::quote('users', 'mysql'));
        $this->assertSame('"users"', Blueprint::quote('users', 'sqlite'));
    }
}
