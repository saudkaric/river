<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Database\Migrations\Migrator;

class MigrateStatusCommand extends Command
{
    protected string $name = 'migrate:status';
    protected string $description = 'Show the status of each migration';

    public function __construct(Application $app, private Migrator $migrator)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        $rows = $this->migrator->status();

        if ($rows === []) {
            $this->line('No migrations found.');

            return 0;
        }

        foreach ($rows as [$name, $ran, $batch]) {
            $ran
                ? $this->info(sprintf('Ran      [%d]  %s', $batch, $name))
                : $this->comment(sprintf('Pending       %s', $name));
        }

        return 0;
    }
}
