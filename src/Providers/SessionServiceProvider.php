<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Session\Session;

class SessionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Session::class, function () {
            $config = $this->app->make(Config::class);

            $secure = $config->get('session.secure');
            $secure = $secure === null
                ? str_starts_with((string) $config->get('app.url', ''), 'https://')
                : (bool) $secure;

            return new Session(
                $this->app->basePath((string) $config->get('session.path', 'storage/sessions')),
                $secure,
                (int) $config->get('session.lifetime', 7200),
                (string) $config->get('session.driver', 'file'),
            );
        });
    }
}
