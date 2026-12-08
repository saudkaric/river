<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Database\Schema\Blueprint;

class BlueprintSoftDeletesTest extends TestCase
{
    public function testSoftDeletesInCreate(): void
    {
        $table = new Blueprint('posts', 'mysql');
        $table->id();
        $table->softDeletes();

        $this->assertStringContainsString('`deleted_at` timestamp null', $table->toSql()[0]);
    }

    public function testCustomColumnName(): void
    {
        $table = new Blueprint('posts', 'mysql');
        $table->softDeletes('removed_at');

        $this->assertStringContainsString('`removed_at` timestamp null', $table->toSql()[0]);
    }

    public function testSoftDeletesInAlterAndDrop(): void
    {
        $add = new Blueprint('posts', 'mysql', alter: true);
        $add->softDeletes();

        $drop = new Blueprint('posts', 'mysql', alter: true);
        $drop->dropSoftDeletes();

        $this->assertSame(['alter table `posts` add column `deleted_at` timestamp null'], $add->toSql());
        $this->assertSame(['alter table `posts` drop column `deleted_at`'], $drop->toSql());
    }
}
