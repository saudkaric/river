<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Filesystem\FilesystemManager;

class FilesystemServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FilesystemManager::class, fn() => new FilesystemManager($this->app, $this->app->make(Config::class)));
    }
}
