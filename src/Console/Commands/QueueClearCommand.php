<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Queue\QueueManager;

class QueueClearCommand extends Command
{
    protected string $name = 'queue:clear';
    protected string $description = 'Delete all waiting jobs from a queue (--queue=default --connection=database)';

    public function __construct(Application $app, private QueueManager $queues)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        $queue = is_string($options['queue'] ?? null) ? $options['queue'] : null;
        $connection = is_string($options['connection'] ?? null) ? $options['connection'] : null;

        $this->info('Cleared ' . $this->queues->clear($queue, $connection) . ' job(s).');

        return 0;
    }
}
