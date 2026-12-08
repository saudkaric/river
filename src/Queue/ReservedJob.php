<?php

declare(strict_types=1);

namespace River\Core\Queue;

/** Job koji je worker uzeo iz reda. */
class ReservedJob
{
    public function __construct(
        private QueueDriver $driver,
        public readonly string|int $id,
        public readonly string $queue,
        public readonly string $payload,
        public readonly int $attempts,
    ) {}

    public function name(): string
    {
        return JobPayload::name($this->payload);
    }

    public function job(): Job
    {
        return JobPayload::job($this->payload);
    }

    public function delete(): void
    {
        $this->driver->delete($this->id);
    }

    public function release(int $delay = 0): void
    {
        $this->driver->release($this->id, $delay);
    }
}
