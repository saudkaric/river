<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Queue\QueueManager;
use River\Core\Queue\Worker;
use Throwable;

class QueueWorkCommand extends Command
{
    protected string $name = 'queue:work';
    protected string $description = 'Process jobs from the queue (--queue=a,b --sleep=3 --max-jobs= --max-time= --memory=128 --stop-when-empty --once)';

    public function __construct(Application $app, private Worker $worker, private QueueManager $queues)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        $connection = is_string($options['connection'] ?? null) ? $options['connection'] : $this->queues->connectionName();
        $driver = config("queue.connections.$connection.driver");

        if ($driver === null) {
            $this->error("Queue connection [$connection] is not configured.");

            return 1;
        }

        if ($driver === 'sync') {
            $this->error("Connection [$connection] uses the sync driver, jobs run immediately. Set QUEUE_CONNECTION=database in .env.");

            return 1;
        }

        $queues = array_values(array_filter(array_map('trim', explode(
            ',',
            is_string($options['queue'] ?? null) ? $options['queue'] : $this->queues->defaultQueue($connection)
        ))));

        $once = isset($options['once']);

        $this->info(sprintf('Working [%s] on connection [%s]. Ctrl+C stops after the current job.', implode(', ', $queues), $connection));

        $processed = $this->worker->work($connection, $queues, [
            'sleep'           => (int) ($options['sleep'] ?? 3),
            'max_jobs'        => $once ? 1 : (int) ($options['max-jobs'] ?? 0),
            'max_time'        => (int) ($options['max-time'] ?? 0),
            'memory'          => (int) ($options['memory'] ?? 128),
            'stop_when_empty' => $once || isset($options['stop-when-empty']),
        ], $this->reporter());

        $this->line("Processed $processed job(s).");

        return 0;
    }

    private function reporter(): callable
    {
        return function (string $status, string $name, array $info): void {
            $time = date('H:i:s');
            $attempt = $info['attempt'] ?? 1;
            /** @var Throwable|null $e */
            $e = $info['exception'] ?? null;

            match ($status) {
                'processing' => $this->line("[$time] Processing: $name"),
                'processed'  => $this->info("[$time] Processed:  $name"),
                'retrying'   => $this->comment("[$time] Retrying:   $name in {$info['delay']}s (attempt $attempt): " . $e?->getMessage()),
                'failed'     => $this->error("[$time] Failed:     $name (attempt $attempt): " . $e?->getMessage()),
                default      => null,
            };
        };
    }
}
