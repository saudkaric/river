<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;

class OptimizeClearCommand extends Command
{
    protected string $name = 'optimize:clear';
    protected string $description = 'Remove the cached config and flush the application cache';

    public function handle(array $args, array $options): int
    {
        $this->app->make(ConfigClearCommand::class)->handle([], []);

        return $this->app->make(CacheClearCommand::class)->handle([], []);
    }
}
