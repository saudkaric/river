<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Cache\Store;
use River\Core\Console\Command;

class CacheClearCommand extends Command
{
    protected string $name = 'cache:clear';
    protected string $description = 'Flush the application cache';

    public function handle(array $args, array $options): int
    {
        $this->app->make(Store::class)->flush();
        $this->info('Cache cleared.');

        return 0;
    }
}
