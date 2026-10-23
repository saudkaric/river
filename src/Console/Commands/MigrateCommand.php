<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Database\Migrations\Migrator;

class MigrateCommand extends Command
{
    protected string $name = 'migrate';
    protected string $description = 'Run all pending migrations';

    public function __construct(Application $app, private Migrator $migrator)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        $ran = $this->migrator->run(fn(string $name) => $this->info("Migrated:    $name"));

        if ($ran === []) {
            $this->line('Nothing to migrate.');
        }

        return 0;
    }
}
