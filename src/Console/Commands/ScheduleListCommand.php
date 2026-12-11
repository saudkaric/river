<?php

declare(strict_types=1);

namespace River\Core\Console\Commands;

use DateTimeImmutable;
use River\Core\Console\Command;
use River\Core\Console\Scheduling\Schedule;

class ScheduleListCommand extends Command
{
    protected string $name = 'schedule:list';
    protected string $description = 'Show the scheduled tasks and when each runs next';

    public function handle(array $args, array $options): int
    {
        $schedule = $this->app->make(Schedule::class)->loadFrom($this->app->basePath('routes/console.php'));

        if ($schedule->events() === []) {
            $this->line('No scheduled tasks. Define them in routes/console.php.');

            return 0;
        }

        $now = new DateTimeImmutable();

        foreach ($schedule->events() as $event) {
            $next = $event->nextRun($now);

            $this->line(sprintf('  %-16s  next: %-16s  %s', $event->expression(), $next?->format('Y-m-d H:i') ?? 'never', $event->description()));
        }

        return 0;
    }
}
