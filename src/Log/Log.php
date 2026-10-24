<?php

declare(strict_types=1);

namespace River\Core\Log;

/**
 * @method static void debug(string $message, array $context = [])
 * @method static void info(string $message, array $context = [])
 * @method static void notice(string $message, array $context = [])
 * @method static void warning(string $message, array $context = [])
 * @method static void error(string $message, array $context = [])
 * @method static void critical(string $message, array $context = [])
 */
class Log
{
    public static function __callStatic(string $name, array $args): mixed
    {
        return app(Logger::class)->$name(...$args);
    }
}
