<?php

declare(strict_types=1);

namespace River\Core\Queue;

interface QueueDriver
{
    public function push(Job $job, string $queue, int $delay = 0): string|int;

    /** Gotov payload (queue:retry). */
    public function pushRaw(string $payload, string $queue, int $delay = 0): string|int;

    /** Uzima sljedeći raspoloživi job i rezerviše ga (null ako nema). */
    public function pop(string $queue): ?ReservedJob;

    public function size(string $queue): int;

    /** Briše sve jobove iz reda; vraća koliko ih je bilo. */
    public function clear(string $queue): int;

    public function delete(string|int $id): void;

    public function release(string|int $id, int $delay): void;
}
