<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Cache\FileStore;
use River\Core\Cache\Store;
use River\Core\Config\Config;

class CacheServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Store::class, fn() => new FileStore(
            (string) $this->app->make(Config::class)->get('cache.path')
        ));
    }
}
