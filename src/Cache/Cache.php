<?php

declare(strict_types=1);

namespace River\Core\Cache;

/**
 * @method static void put(string $key, mixed $value, int $ttl = 0)
 * @method static mixed get(string $key, mixed $default = null)
 * @method static bool has(string $key)
 * @method static void forget(string $key)
 * @method static mixed pull(string $key, mixed $default = null)
 * @method static mixed remember(string $key, int $ttl, \Closure $callback)
 * @method static int increment(string $key, int $amount = 1, int $ttl = 0)
 * @method static ?int ttl(string $key)
 * @method static void flush()
 */
class Cache
{
    public static function __callStatic(string $name, array $args): mixed
    {
        return app(Store::class)->$name(...$args);
    }
}
