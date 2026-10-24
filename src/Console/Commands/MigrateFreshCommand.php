<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Application;
use River\Core\Console\Command;
use River\Core\Database\Migrations\Migrator;
use River\Core\Database\Schema\Schema;

class MigrateFreshCommand extends Command
{
    protected string $name = 'migrate:fresh';
    protected string $description = 'Drop ALL tables and re-run all migrations (--seed to seed afterwards)';

    public function __construct(Application $app, private Migrator $migrator)
    {
        parent::__construct($app);
    }

    public function handle(array $args, array $options): int
    {
        if (config('app.env') === 'production' && !isset($options['force'])) {
            $this->error('Application is in production. Use --force to continue.');

            return 1;
        }

        Schema::dropAllTables();
        $this->comment('Dropped all tables.');

        $this->migrator->run(fn(string $name) => $this->info("Migrated:    $name"));

        if (isset($options['seed'])) {
            return $this->app->make(DbSeedCommand::class)->handle([], []);
        }

        return 0;
    }
}
