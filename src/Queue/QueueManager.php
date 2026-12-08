<?php

declare(strict_types=1);

namespace River\Core\Queue;

use InvalidArgumentException;
use River\Core\Config\Config;
use River\Core\Container\Container;
use River\Core\Database\DB;

class QueueManager
{
    /** @var array<string, QueueDriver> */
    private array $drivers = [];

    public function __construct(protected Container $container, protected Config $config) {}

    public function connectionName(): string
    {
        return (string) $this->config->get('queue.default', 'sync');
    }

    public function defaultQueue(?string $connection = null): string
    {
        $connection ??= $this->connectionName();

        return (string) $this->config->get("queue.connections.$connection.queue", 'default');
    }

    public function connection(?string $name = null): QueueDriver
    {
        $name ??= $this->connectionName();

        return $this->drivers[$name] ??= $this->make($name);
    }

    public function push(Job $job, ?string $queue = null): string|int
    {
        $connection = $job->connection;

        return $this->connection($connection)->push($job, $queue ?? $job->queue ?? $this->defaultQueue($connection), $job->delay);
    }

    public function later(int $delay, Job $job, ?string $queue = null): string|int
    {
        $job->delay = $delay;

        return $this->push($job, $queue);
    }

    public function size(?string $queue = null, ?string $connection = null): int
    {
        return $this->connection($connection)->size($queue ?? $this->defaultQueue($connection));
    }

    public function clear(?string $queue = null, ?string $connection = null): int
    {
        return $this->connection($connection)->clear($queue ?? $this->defaultQueue($connection));
    }

    private function make(string $name): QueueDriver
    {
        $config = $this->config->get("queue.connections.$name");

        if (!is_array($config)) {
            throw new InvalidArgumentException("Queue connection [$name] is not configured.");
        }

        return match ($config['driver'] ?? null) {
            'sync'     => new SyncQueue($this->container),
            'database' => new DatabaseQueue(DB::connection(), $config['table'] ?? 'jobs', (int) ($config['retry_after'] ?? 90)),
            default    => throw new InvalidArgumentException("Unsupported queue driver for connection [$name]."),
        };
    }
}
