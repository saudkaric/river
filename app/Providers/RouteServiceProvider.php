<?php

declare(strict_types=1);

namespace App\Providers;

use App\Middleware\TimerMiddleware;
use River\Core\Middleware\StartSession;
use River\Core\Middleware\VerifyCsrfToken;
use River\Core\Providers\ServiceProvider;
use River\Core\Routing\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // globalni middleware, redoslijed je bitan (sesija prije CSRF-a)
        $this->app->middleware(TimerMiddleware::class)
            ->middleware(StartSession::class)
            ->middleware(VerifyCsrfToken::class);

        Route::setRouter($this->app->router());

        $this->loadRoutes('routes/web.php');
    }

    /** Fajl se učitava u izolovanom scope-u, bez $this. */
    private function loadRoutes(string $file): void
    {
        $path = $this->app->basePath($file);

        (static function () use ($path) {
            require $path;
        })();
    }
}
