<?php

declare(strict_types=1);

namespace River\Core\Database;

/**
 * @method static QueryBuilder table(string $table)
 * @method static array select(string $sql, array $bindings = [])
 * @method static ?array selectOne(string $sql, array $bindings = [])
 * @method static int statement(string $sql, array $bindings = [])
 * @method static mixed transaction(\Closure $callback)
 */
class DB
{
    public static function connection(): Connection
    {
        return app(Connection::class);
    }

    public static function __callStatic(string $name, array $args): mixed
    {
        return self::connection()->$name(...$args);
    }
}
