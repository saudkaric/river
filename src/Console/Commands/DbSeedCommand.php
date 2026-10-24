<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use River\Core\Console\Command;

class DbSeedCommand extends Command
{
    protected string $name = 'db:seed';
    protected string $description = 'Run database seeders (--class=UserSeeder for a single one)';

    public function handle(array $args, array $options): int
    {
        $class = is_string($options['class'] ?? null) ? $options['class'] : 'DatabaseSeeder';

        if (!str_contains($class, '\\')) {
            $class = 'Database\\Seeders\\' . $class;
        }

        if (!class_exists($class)) {
            $this->error("Seeder [$class] not found.");

            return 1;
        }

        $this->app->make($class)->run();
        $this->info("Seeded: $class");

        return 0;
    }
}
