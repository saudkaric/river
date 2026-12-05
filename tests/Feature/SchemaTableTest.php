<?php

declare(strict_types=1);

namespace Tests\Feature;

use PDOException;
use River\Core\Database\DB;
use River\Core\Database\Schema\Blueprint;
use River\Core\Database\Schema\Schema;
use Tests\TestCase;

/**
 * DDL u MySQL-u automatski commit-uje transakciju, pa ovaj test NE koristi
 * transakcijski rollback nego pravi i briše svoju tabelu.
 */
class SchemaTableTest extends TestCase
{
    private const TABLE = 'schema_alter_tmp';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists(self::TABLE);

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->id();
            $table->string('name', 20);
            $table->string('legacy')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists(self::TABLE);

        parent::tearDown();
    }

    public function testHasColumn(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'name'));
        $this->assertFalse(Schema::hasColumn(self::TABLE, 'phone'));
    }

    public function testAddColumn(): void
    {
        DB::table(self::TABLE)->insert(['name' => 'Saud']);

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->string('phone', 30)->nullable();
            $table->boolean('active')->default(true);
        });

        $this->assertTrue(Schema::hasColumn(self::TABLE, 'phone'));

        $row = DB::table(self::TABLE)->first();

        $this->assertNull($row['phone']);
        $this->assertEquals(1, $row['active']);   // postojeći redovi dobijaju default
    }

    public function testRenameColumnKeepsData(): void
    {
        DB::table(self::TABLE)->insert(['name' => 'Saud']);

        Schema::table(self::TABLE, fn(Blueprint $table) => $table->renameColumn('name', 'full_name'));

        $this->assertFalse(Schema::hasColumn(self::TABLE, 'name'));
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'full_name'));
        $this->assertSame('Saud', DB::table(self::TABLE)->first()['full_name']);
    }

    public function testDropColumn(): void
    {
        Schema::table(self::TABLE, fn(Blueprint $table) => $table->dropColumn('legacy'));

        $this->assertFalse(Schema::hasColumn(self::TABLE, 'legacy'));
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'name'));
    }

    public function testUniqueIndexIsEnforcedAndCanBeDropped(): void
    {
        Schema::table(self::TABLE, fn(Blueprint $table) => $table->unique('name'));

        DB::table(self::TABLE)->insert(['name' => 'same']);

        try {
            DB::table(self::TABLE)->insert(['name' => 'same']);
            $this->fail('Duplicate should be rejected by the unique index.');
        } catch (PDOException) {
            $this->addToAssertionCount(1);
        }

        Schema::table(self::TABLE, fn(Blueprint $table) => $table->dropUnique(['name']));

        DB::table(self::TABLE)->insert(['name' => 'same']);

        $this->assertSame(2, DB::table(self::TABLE)->where('name', 'same')->count());
    }

    public function testChangeColumnLength(): void
    {
        $long = str_repeat('x', 100);

        Schema::table(self::TABLE, fn(Blueprint $table) => $table->string('name', 150)->change());

        DB::table(self::TABLE)->insert(['name' => $long]);

        $this->assertSame($long, DB::table(self::TABLE)->first()['name']);
    }

    public function testRenameTable(): void
    {
        $other = self::TABLE . '_renamed';
        Schema::dropIfExists($other);

        Schema::rename(self::TABLE, $other);

        try {
            $this->assertFalse(Schema::hasTable(self::TABLE));
            $this->assertTrue(Schema::hasTable($other));
        } finally {
            Schema::dropIfExists($other);
        }
    }
}
