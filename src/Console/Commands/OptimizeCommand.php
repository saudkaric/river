<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;

class OptimizeCommand extends Command
{
    protected string $name = 'optimize';
    protected string $description = 'Cache everything that can be cached for production (config)';

    public function handle(array $args, array $options): int
    {
        return $this->app->make(ConfigCacheCommand::class)->handle([], []);
    }
}
