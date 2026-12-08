<?php

declare(strict_types=1);

namespace River\Core\Queue;

use Closure;
use PDOException;
use River\Core\Cache\Store;
use River\Core\Container\Container;
use River\Core\Database\DB;
use Throwable;

class Worker
{
    /** php craft queue:restart postavlja ovaj ključ; worker ga provjerava i izlazi kad se promijeni. */
    public const RESTART_KEY = 'river:queue:restart';

    private bool $quit = false;

    public function __construct(
        private QueueManager $queues,
        private FailedJobRepository $failed,
        private Container $container,
    ) {}

    /**
     * Petlja workera. Opcije: sleep (s), max_jobs, max_time (s), stop_when_empty, memory (MB).
     * $report(status, jobName, info) dobija: processing | processed | retrying | failed.
     *
     * @param string[] $queues  redom po prioritetu
     * @return int broj obrađenih jobova
     */
    public function work(string $connection, array $queues, array $options = [], ?Closure $report = null): int
    {
        $sleep = (int) ($options['sleep'] ?? 3);
        $maxJobs = (int) ($options['max_jobs'] ?? 0);
        $maxTime = (int) ($options['max_time'] ?? 0);
        $memory = (int) ($options['memory'] ?? 128);
        $stopWhenEmpty = (bool) ($options['stop_when_empty'] ?? false);

        $this->quit = false;
        $signals = $this->listenForSignals();
        $started = time();
        $restartedAt = $this->restartSignal();
        $processed = 0;

        try {
            while (!$this->quit) {
                if ($this->restartSignal() !== $restartedAt) {
                    break;
                }

                try {
                    $ran = $this->runNextJob($connection, $queues, $report);
                } catch (PDOException $e) {
                    // veza sa bazom pala (npr. "MySQL server has gone away" nakon dugog mirovanja)
                    logger()->error('Queue worker lost the database connection', ['exception' => $e->getMessage()]);
                    DB::connection()->disconnect();
                    $this->sleep($sleep);

                    continue;
                }

                if ($ran) {
                    $processed++;
                } elseif ($stopWhenEmpty) {
                    break;
                } else {
                    $this->sleep($sleep);
                }

                if ($maxJobs > 0 && $processed >= $maxJobs) {
                    break;
                }

                if ($maxTime > 0 && time() - $started >= $maxTime) {
                    break;
                }

                if ($memory > 0 && memory_get_usage(true) / 1048576 >= $memory) {
                    break;   // supervisor ga ponovo pokreće
                }
            }
        } finally {
            if ($signals) {
                $this->restoreSignals();
            }
        }

        return $processed;
    }

    /** Uzima prvi raspoloživi job iz prvog reda koji ga ima. Vraća false ako su svi redovi prazni. */
    public function runNextJob(string $connection, array $queues, ?Closure $report = null): bool
    {
        $driver = $this->queues->connection($connection);

        foreach ($queues as $queue) {
            $reserved = $driver->pop($queue);

            if ($reserved !== null) {
                $this->process($connection, $reserved, $report);

                return true;
            }
        }

        return false;
    }

    public function process(string $connection, ReservedJob $reserved, ?Closure $report = null): void
    {
        $name = $reserved->name();
        $attempt = $reserved->attempts;

        $this->report($report, 'processing', $name, ['attempt' => $attempt]);

        try {
            $job = $reserved->job();
        } catch (Throwable $e) {
            // nečitljiv payload ili obrisan model: ponavljanje ne može pomoći
            $this->fail($connection, $reserved, null, $e, $report);

            return;
        }

        $job->setAttempts($attempt);

        if ($job->tries > 0 && $attempt > $job->tries) {
            // worker je pao usred prethodnih pokušaja pa je rezervacija istekla
            $this->fail($connection, $reserved, $job, new MaxAttemptsExceededException("$name has been attempted too many times."), $report);

            return;
        }

        try {
            if (!method_exists($job, 'handle')) {
                throw new \LogicException($name . ' must define a handle() method.');
            }

            $this->container->call([$job, 'handle']);
        } catch (Throwable $e) {
            $this->handleFailure($connection, $reserved, $job, $e, $report);

            return;
        }

        $reserved->delete();
        $this->report($report, 'processed', $name, ['attempt' => $attempt]);
    }

    public function backoff(Job $job, int $attempts): int
    {
        $backoff = $job->backoff;

        if (!is_array($backoff)) {
            return max(0, (int) $backoff);
        }

        if ($backoff === []) {
            return 0;
        }

        return max(0, (int) array_values($backoff)[min($attempts, count($backoff)) - 1]);
    }

    private function handleFailure(string $connection, ReservedJob $reserved, Job $job, Throwable $e, ?Closure $report): void
    {
        if ($job->tries > 0 && $reserved->attempts >= $job->tries) {
            $this->fail($connection, $reserved, $job, $e, $report);

            return;
        }

        $delay = $this->backoff($job, $reserved->attempts);
        $reserved->release($delay);

        logger()->warning('Job failed, will retry', [
            'job' => $reserved->name(), 'attempt' => $reserved->attempts, 'retry_in' => $delay, 'exception' => $e->getMessage(),
        ]);

        $this->report($report, 'retrying', $reserved->name(), ['attempt' => $reserved->attempts, 'delay' => $delay, 'exception' => $e]);
    }

    private function fail(string $connection, ReservedJob $reserved, ?Job $job, Throwable $e, ?Closure $report): void
    {
        $this->failed->store($connection, $reserved->queue, $reserved->payload, $e);
        $reserved->delete();

        if ($job !== null) {
            try {
                $job->failed($e);
            } catch (Throwable $hook) {
                logger()->error('Job failed() hook threw', ['job' => $reserved->name(), 'exception' => $hook->getMessage()]);
            }
        }

        logger()->error('Job failed', ['job' => $reserved->name(), 'attempts' => $reserved->attempts, 'exception' => $e->getMessage()]);

        $this->report($report, 'failed', $reserved->name(), ['attempt' => $reserved->attempts, 'exception' => $e]);
    }

    private function restartSignal(): mixed
    {
        return $this->container->make(Store::class)->get(self::RESTART_KEY);
    }

    private function report(?Closure $report, string $status, string $name, array $info): void
    {
        if ($report !== null) {
            $report($status, $name, $info);
        }
    }

    private function sleep(int $seconds): void
    {
        for ($i = 0; $i < $seconds * 10 && !$this->quit; $i++) {
            usleep(100_000);
        }
    }

    /** Ctrl+C / SIGTERM: završi trenutni job pa izađi (bez prekidanja usred joba). */
    private function listenForSignals(): bool
    {
        if (!function_exists('pcntl_signal') || !function_exists('pcntl_async_signals')) {
            return false;
        }

        pcntl_async_signals(true);

        foreach ([SIGTERM, SIGINT, SIGQUIT] as $signal) {
            pcntl_signal($signal, fn() => $this->quit = true);
        }

        return true;
    }

    private function restoreSignals(): void
    {
        foreach ([SIGTERM, SIGINT, SIGQUIT] as $signal) {
            pcntl_signal($signal, SIG_DFL);
        }
    }
}
