<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Mail\Mailer;
use River\Core\View\View;

class MailServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Mailer::class, fn() => new Mailer(
            $this->app->make(Config::class),
            $this->app->make(View::class),
        ));
    }
}
