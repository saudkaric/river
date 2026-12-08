<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Queue\FailedJobRepository;
use River\Core\Queue\QueueManager;
use Throwable;

class QueueRetryCommand extends Command
{
    protected string $name = 'queue:retry';
    protected string $description = 'Put failed jobs back on the queue (queue:retry all | queue:retry 3 5)';

    public function __construct(Application $app, private FailedJobRepository $failed, private QueueManager $queues)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        if ($args === []) {
            $this->error('Not enough arguments (missing: id or "all").');

            return 1;
        }

        $rows = $args === ['all']
            ? array_reverse($this->failed->all())
            : array_values(array_filter(array_map(fn($id) => $this->failed->find($id), $args)));

        if ($rows === []) {
            $this->line('No matching failed jobs.');

            return 0;
        }

        $status = 0;

        foreach ($rows as $row) {
            try {
                $this->queues->connection($row['connection'])->pushRaw((string) $row['payload'], (string) $row['queue']);
                $this->failed->forget($row['id']);
                $this->info("Retrying #{$row['id']}");
            } catch (Throwable $e) {
                $status = 1;
                $this->error("#{$row['id']} could not be retried: " . $e->getMessage());
            }
        }

        return $status;
    }
}
