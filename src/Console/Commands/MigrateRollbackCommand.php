<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Database\Migrations\Migrator;

class MigrateRollbackCommand extends Command
{
    protected string $name = 'migrate:rollback';
    protected string $description = 'Roll back the last batch of migrations';

    public function __construct(Application $app, private Migrator $migrator)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        $rolledBack = $this->migrator->rollback(fn(string $name) => $this->comment("Rolled back: $name"));

        if ($rolledBack === []) {
            $this->line('Nothing to roll back.');
        }

        return 0;
    }
}
