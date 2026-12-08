<?php

declare(strict_types=1);

namespace River\Core\Queue;

use River\Core\Container\Container;
use Throwable;

/** Izvršava job odmah, u istom procesu (razvoj i testovi). Greška se baca dalje, nakon failed() hook-a. */
class SyncQueue implements QueueDriver
{
    public function __construct(private Container $container) {}

    public function push(Job $job, string $queue, int $delay = 0): string|int
    {
        $job->setAttempts(1);

        try {
            $this->container->call([$job, 'handle']);
        } catch (Throwable $e) {
            try {
                $job->failed($e);
            } catch (Throwable) {
                // hook ne smije sakriti originalnu grešku
            }

            throw $e;
        }

        return 0;
    }

    public function pushRaw(string $payload, string $queue, int $delay = 0): string|int
    {
        return $this->push(JobPayload::job($payload), $queue, $delay);
    }

    public function pop(string $queue): ?ReservedJob { return null; }
    public function size(string $queue): int         { return 0; }
    public function clear(string $queue): int        { return 0; }
    public function delete(string|int $id): void     {}
    public function release(string|int $id, int $delay): void {}
}
