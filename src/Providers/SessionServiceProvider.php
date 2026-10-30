<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Session\Session;

class SessionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Session::class, fn() => new Session(
            $this->app->basePath('storage/sessions'),
            str_starts_with((string) $this->app->make(Config::class)->get('app.url', ''), 'https://'),
        ));
    }
}
