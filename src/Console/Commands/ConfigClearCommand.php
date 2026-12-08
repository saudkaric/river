<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;

class ConfigClearCommand extends Command
{
    protected string $name = 'config:clear';
    protected string $description = 'Remove the cached config file';

    public function handle(array $args, array $options): int
    {
        $file = $this->app->configCachePath();

        if (is_file($file)) {
            unlink($file);
        }

        $this->info('Configuration cache cleared.');

        return 0;
    }
}
