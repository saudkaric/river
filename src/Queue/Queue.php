<?php

declare(strict_types=1);

namespace River\Core\Queue;

/**
 * @method static string|int push(Job $job, ?string $queue = null)
 * @method static string|int later(int $delay, Job $job, ?string $queue = null)
 * @method static int size(?string $queue = null, ?string $connection = null)
 * @method static int clear(?string $queue = null, ?string $connection = null)
 * @method static QueueDriver connection(?string $name = null)
 */
class Queue
{
    public static function __callStatic(string $name, array $args): mixed
    {
        return app(QueueManager::class)->$name(...$args);
    }
}
