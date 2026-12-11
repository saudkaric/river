<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use DateTimeImmutable;
use River\Core\Console\Command;
use River\Core\Console\Kernel;
use River\Core\Console\Scheduling\Event;
use River\Core\Console\Scheduling\Schedule;
use Throwable;

class ScheduleRunCommand extends Command
{
    protected string $name = 'schedule:run';
    protected string $description = 'Run the scheduled tasks that are due (cron: * * * * * php craft schedule:run). --at="2026-12-11 08:00" simulates a time';

    public function handle(array $args, array $options): int
    {
        try {
            $at = $options['at'] ?? null;
            $now = is_string($at) ? new DateTimeImmutable($at) : new DateTimeImmutable();
        } catch (Throwable) {
            $this->error('Invalid --at value.');

            return 1;
        }

        $schedule = $this->app->make(Schedule::class)->loadFrom($this->app->basePath('routes/console.php'));
        $due = $schedule->dueEvents($now, (string) config('app.env'));

        if ($due === []) {
            $this->line('No scheduled tasks are due.');

            return 0;
        }

        $kernel = new Kernel($this->app);
        $failed = 0;

        foreach ($due as $event) {
            $this->comment('Running: ' . $event->description());

            try {
                $code = $event->run($kernel);
            } catch (Throwable $e) {
                $this->error('Failed:  ' . $event->description() . ' (' . $e::class . ': ' . $e->getMessage() . ')');
                $failed++;

                continue;
            }

            if ($code === Event::SKIPPED) {
                $this->comment('Skipped: ' . $event->description() . ' (previous run is still going)');
            } elseif ($code !== 0) {
                $this->error('Failed:  ' . $event->description() . " (exit code $code)");
                $failed++;
            } else {
                $this->info('Done:    ' . $event->description());
            }
        }

        return $failed > 0 ? 1 : 0;
    }
}
