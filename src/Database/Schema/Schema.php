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
}
