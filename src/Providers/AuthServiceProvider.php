<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Auth\AuthManager;
use River\Core\Config\Config;
use River\Core\Session\Session;

class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuthManager::class, fn() => new AuthManager(
            $this->app->make(Session::class),
            $this->app->make(Config::class),
        ));
    }
}
