<?php

declare(strict_types=1);

namespace River\Core\Console;

use Throwable;
use River\Core\Application;
use River\Core\Console\Commands\MakeControllerCommand;
use River\Core\Console\Commands\MakeMiddlewareCommand;
use River\Core\Console\Commands\MakeMigrationCommand;
use River\Core\Console\Commands\MigrateCommand;
use River\Core\Console\Commands\MigrateRollbackCommand;
use River\Core\Console\Commands\MigrateStatusCommand;
use River\Core\Console\Commands\MakeModelCommand;
use River\Core\Console\Commands\RouteListCommand;
use River\Core\Console\Commands\DbSeedCommand;
use River\Core\Console\Commands\MigrateFreshCommand;
use River\Core\Console\Commands\MakeFactoryCommand;
use River\Core\Console\Commands\MakeSeederCommand;
use River\Core\Console\Commands\MakeRequestCommand;
use River\Core\Console\Commands\MakeMailCommand;
use River\Core\Console\Commands\CacheClearCommand;
use River\Core\Console\Commands\MakeProviderCommand;
use River\Core\Console\Commands\TinkerCommand;
use River\Core\Console\Commands\QueueWorkCommand;
use River\Core\Console\Commands\QueueFailedCommand;
use River\Core\Console\Commands\QueueRetryCommand;
use River\Core\Console\Commands\QueueForgetCommand;
use River\Core\Console\Commands\QueueFlushCommand;
use River\Core\Console\Commands\QueueClearCommand;
use River\Core\Console\Commands\MakeJobCommand;
use River\Core\Console\Commands\ConfigCacheCommand;
use River\Core\Console\Commands\ConfigClearCommand;
use River\Core\Console\Commands\OptimizeCommand;
use River\Core\Console\Commands\OptimizeClearCommand;
use River\Core\Console\Commands\QueueRestartCommand;
use River\Core\Console\Commands\ScheduleRunCommand;
use River\Core\Console\Commands\ScheduleListCommand;
use River\Core\Console\Commands\StorageLinkCommand;

class Kernel
{
    private const COMMANDS = [
        MigrateCommand::class,
        MigrateRollbackCommand::class,
        MigrateStatusCommand::class,
        MakeMigrationCommand::class,
        MakeControllerCommand::class,
        MakeMiddlewareCommand::class,
        MakeModelCommand::class,
        RouteListCommand::class,
        DbSeedCommand::class,
        MigrateFreshCommand::class,
        MakeSeederCommand::class,
        MakeFactoryCommand::class,
        MakeRequestCommand::class,
        MakeMailCommand::class,
        CacheClearCommand::class,
        MakeProviderCommand::class,
        TinkerCommand::class,
        QueueWorkCommand::class,
        QueueFailedCommand::class,
        QueueRetryCommand::class,
        QueueForgetCommand::class,
        QueueFlushCommand::class,
        QueueClearCommand::class,
        MakeJobCommand::class,
        ConfigCacheCommand::class,
        ConfigClearCommand::class,
        OptimizeCommand::class,
        OptimizeClearCommand::class,
        QueueRestartCommand::class,
        ScheduleRunCommand::class,
        ScheduleListCommand::class,
        StorageLinkCommand::class,
    ];

    /** @var array<string, Command> */
    private array $commands = [];

    public function __construct(private Application $app)
    {
        foreach (self::COMMANDS as $class) {
            $this->register($class);
        }

        foreach ((array) config('app.commands', []) as $class) {
            $this->register($class);
        }
    }

    public function register(string $class): void
    {
        $command = $this->app->make($class);
        $this->commands[$command->name()] = $command;
    }

    public function run(array $argv): int
    {
        array_shift($argv);
        $name = array_shift($argv);

        if ($name === null || in_array($name, ['list', 'help', '--help', '-h'], true)) {
            return $this->list();
        }

        $command = $this->commands[$name] ?? null;

        if ($command === null) {
            fwrite(STDERR, "\033[31mCommand \"$name\" is not defined.\033[0m\n\n");
            $this->list();

            return 1;
        }

        $args = [];
        $options = [];

        foreach ($argv as $token) {
            if (str_starts_with($token, '--')) {
                [$key, $value] = explode('=', substr($token, 2), 2) + [1 => true];
                $options[$key] = $value;
            } else {
                $args[] = $token;
            }
        }

        try {
            return $command->handle($args, $options);
        } catch (Throwable $e) {
            fwrite(STDERR, "\033[31m" . $e::class . ': ' . $e->getMessage() . "\033[0m\n");

            if (config('app.debug')) {
                fwrite(STDERR, $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString() . "\n");
            }

            return 1;
        }
    }

    private function list(): int
    {
        echo "River craft\n\nUsage:\n  php craft <command> [arguments] [--options]\n\nCommands:\n";

        ksort($this->commands);

        foreach ($this->commands as $name => $command) {
            printf("  \033[32m%-20s\033[0m %s\n", $name, $command->description());
        }

        return 0;
    }
}
