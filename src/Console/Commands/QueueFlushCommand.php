<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Queue\FailedJobRepository;

class QueueFlushCommand extends Command
{
    protected string $name = 'queue:flush';
    protected string $description = 'Delete all failed jobs';

    public function __construct(Application $app, private FailedJobRepository $failed)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        $this->info('Deleted ' . $this->failed->flush() . ' failed job(s).');

        return 0;
    }
}
