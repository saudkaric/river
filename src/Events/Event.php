<?php

declare(strict_types=1);

namespace River\Core\Events;

/**
 * @method static void listen(string|array $events, mixed $listener)
 * @method static array dispatch(string|object $event, array $payload = [])
 * @method static bool hasListeners(string $event)
 * @method static void forget(string $event)
 */
class Event
{
    public static function __callStatic(string $name, array $args): mixed
    {
        return app(Dispatcher::class)->$name(...$args);
    }
}
