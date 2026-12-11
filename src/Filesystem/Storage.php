<?php

declare(strict_types=1);

namespace River\Core\Filesystem;

/**
 * Storage::put('a.txt', 'x')              (zadani disk)
 * Storage::disk('public')->put(...)
 *
 * @method static bool put(string $path, string $contents)
 * @method static string get(string $path)
 * @method static bool exists(string $path)
 * @method static bool delete(string|array $paths)
 * @method static string url(string $path)
 */
class Storage
{
    public static function manager(): FilesystemManager
    {
        return app(FilesystemManager::class);
    }

    public static function disk(?string $name = null): LocalDisk
    {
        return self::manager()->disk($name);
    }

    public static function fake(?string $name = null): LocalDisk
    {
        return self::manager()->fake($name);
    }

    public static function __callStatic(string $method, array $args): mixed
    {
        return self::disk()->$method(...$args);
    }
}
