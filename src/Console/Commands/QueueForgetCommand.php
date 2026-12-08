<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Queue\FailedJobRepository;

class QueueForgetCommand extends Command
{
    protected string $name = 'queue:forget';
    protected string $description = 'Delete one failed job (queue:forget 3)';

    public function __construct(Application $app, private FailedJobRepository $failed)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        if (!isset($args[0])) {
            $this->error('Not enough arguments (missing: id).');

            return 1;
        }

        if (!$this->failed->forget($args[0])) {
            $this->error("Failed job [{$args[0]}] not found.");

            return 1;
        }

        $this->info('Failed job deleted.');

        return 0;
    }
}
