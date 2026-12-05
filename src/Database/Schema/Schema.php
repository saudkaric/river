<?php

declare(strict_types=1);

namespace River\Core\Database\Schema;

use Closure;
use River\Core\Database\DB;

class Schema
{
    public static function create(string $table, Closure $callback): void
    {
        $connection = DB::connection();
        $blueprint = new Blueprint($table, $connection->driver());

        $callback($blueprint);

        foreach ($blueprint->toSql() as $sql) {
            $connection->statement($sql);
        }
    }

    /**
     * Mijenja postojeću tabelu:
     *
     *   Schema::table('users', function (Blueprint $table) {
     *       $table->string('phone', 30)->nullable()->after('email');
     *       $table->renameColumn('name', 'full_name');
     *       $table->dropColumn('legacy');
     *       $table->unique('phone');
     *   });
     */
    public static function table(string $table, Closure $callback): void
    {
        $connection = DB::connection();
        $blueprint = new Blueprint($table, $connection->driver(), alter: true);

        $callback($blueprint);

        foreach ($blueprint->toSql() as $sql) {
            $connection->statement($sql);
        }
    }

    public static function rename(string $from, string $to): void
    {
        $connection = DB::connection();
        $driver = $connection->driver();

        $connection->statement(
            'alter table ' . Blueprint::quote($from, $driver) . ' rename to ' . Blueprint::quote($to, $driver)
        );
    }

    public static function dropIfExists(string $table): void
    {
        $connection = DB::connection();

        $connection->statement('drop table if exists ' . Blueprint::quote($table, $connection->driver()));
    }

    public static function hasTable(string $table): bool
    {
        $connection = DB::connection();

        $sql = $connection->driver() === 'mysql'
            ? 'select count(*) as c from information_schema.tables where table_schema = database() and table_name = ?'
            : "select count(*) as c from sqlite_master where type = 'table' and name = ?";

        return (int) ($connection->selectOne($sql, [$table])['c'] ?? 0) > 0;
    }

    public static function hasColumn(string $table, string $column): bool
    {
        $connection = DB::connection();

        $sql = $connection->driver() === 'mysql'
            ? 'select count(*) as c from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?'
            : 'select count(*) as c from pragma_table_info(?) where name = ?';

        return (int) ($connection->selectOne($sql, [$table, $column])['c'] ?? 0) > 0;
    }

    /** Briše sve tabele (za migrate:fresh). */
    public static function dropAllTables(): void
    {
        $connection = DB::connection();
        $driver = $connection->driver();

        if ($driver === 'mysql') {
            $tables = array_column(
                $connection->select('select table_name as name from information_schema.tables where table_schema = database() and table_type = ?', ['BASE TABLE']),
                'name'
            );
            $off = 'set foreign_key_checks = 0';
            $on = 'set foreign_key_checks = 1';
        } else {
            $tables = array_column(
                $connection->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"),
                'name'
            );
            $off = 'pragma foreign_keys = off';
            $on = 'pragma foreign_keys = on';
        }

        $connection->statement($off);

        foreach ($tables as $table) {
            $connection->statement('drop table if exists ' . Blueprint::quote($table, $driver));
        }

        $connection->statement($on);
    }
}
