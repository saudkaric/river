<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Cache\Store;
use River\Core\Console\Command;
use River\Core\Queue\Worker;

class QueueRestartCommand extends Command
{
    protected string $name = 'queue:restart';
    protected string $description = 'Tell running queue workers to exit after their current job (run after each deploy)';

    public function handle(array $args, array $options): int
    {
        $this->app->make(Store::class)->put(Worker::RESTART_KEY, microtime(true));

        $this->info('Restart signal sent. Supervisor/systemd starts the workers again with the new code.');

        return 0;
    }
}
