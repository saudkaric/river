<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Database\DB;
use River\Core\Queue\FailedJobRepository;
use River\Core\Queue\QueueManager;
use River\Core\Queue\Worker;

class QueueServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(QueueManager::class, fn() => new QueueManager($this->app, $this->app->make(Config::class)));

        $this->app->singleton(FailedJobRepository::class, fn() => new FailedJobRepository(
            DB::connection(),
            (string) $this->app->make(Config::class)->get('queue.failed.table', 'failed_jobs'),
        ));

        $this->app->bind(Worker::class, fn() => new Worker(
            $this->app->make(QueueManager::class),
            $this->app->make(FailedJobRepository::class),
            $this->app,
        ));
    }
}
