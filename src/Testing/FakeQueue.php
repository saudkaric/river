<?php

declare(strict_types=1);

namespace River\Core\Testing;

use PHPUnit\Framework\Assert;
use River\Core\Queue\Job;
use River\Core\Queue\QueueManager;

/** Ništa ne izvršava ni ne upisuje, samo pamti jobove. U testu: $queue = $this->fakeQueue(); */
class FakeQueue extends QueueManager
{
    /** @var array<int, array{job: Job, queue: string}> */
    public array $pushed = [];

    public function push(Job $job, ?string $queue = null): string|int
    {
        $this->pushed[] = ['job' => $job, 'queue' => $queue ?? $job->queue ?? $this->defaultQueue($job->connection)];

        return 0;
    }

    /** @return Job[] */
    public function pushedJobs(string $class): array
    {
        return array_values(array_map(
            fn($p) => $p['job'],
            array_filter($this->pushed, fn($p) => $p['job'] instanceof $class)
        ));
    }

    public function assertPushed(string $class, ?callable $callback = null): static
    {
        foreach ($this->pushedJobs($class) as $job) {
            if ($callback === null || $callback($job)) {
                Assert::assertTrue(true);

                return $this;
            }
        }

        Assert::fail("Expected job [$class] to be pushed" . ($callback !== null ? ' matching the callback' : '') . '.');
    }

    public function assertPushedOn(string $queue, string $class): static
    {
        foreach ($this->pushed as $p) {
            if ($p['queue'] === $queue && $p['job'] instanceof $class) {
                Assert::assertTrue(true);

                return $this;
            }
        }

        Assert::fail("Expected job [$class] to be pushed on queue [$queue].");
    }

    public function assertPushedTimes(string $class, int $times): static
    {
        Assert::assertCount($times, $this->pushedJobs($class), "Expected [$class] to be pushed $times time(s).");

        return $this;
    }

    public function assertNotPushed(string $class, ?callable $callback = null): static
    {
        $matching = array_filter($this->pushedJobs($class), fn($job) => $callback === null || $callback($job));

        Assert::assertCount(0, $matching, "Unexpected job [$class] was pushed.");

        return $this;
    }

    public function assertNothingPushed(): static
    {
        Assert::assertCount(0, $this->pushed, 'Jobs were pushed unexpectedly.');

        return $this;
    }
}
