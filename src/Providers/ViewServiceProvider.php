<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\View\View;

class ViewServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(View::class, fn() => new View(
            $this->app->basePath('resources/views'),
            $this->app->basePath('storage/views'),
        ));
    }
}
