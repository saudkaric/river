<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Console\Scheduling\Schedule;

class ScheduleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Schedule::class, fn() => new Schedule($this->app->basePath('storage/cache')));
    }
}
