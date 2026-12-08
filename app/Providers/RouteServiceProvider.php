<?php

declare(strict_types=1);

namespace App\Providers;

use App\Middleware\TimerMiddleware;
use River\Core\Middleware\HandleCors;
use River\Core\Middleware\StartSession;
use River\Core\Middleware\ThrottleRequests;
use River\Core\Middleware\VerifyCsrfToken;
use River\Core\Providers\ServiceProvider;
use River\Core\Routing\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // globalno za sve (CORS mora prvi: odgovara na preflight prije rutiranja)
        $this->app->middleware(HandleCors::class);
        $this->app->middleware(TimerMiddleware::class);

        Route::setRouter($this->app->router());

        // web: sesija + CSRF (redoslijed je bitan)
        Route::group([
            'middleware' => [StartSession::class, VerifyCsrfToken::class],
        ], function () {
            $this->loadRoutes('routes/web.php');
        });

        // api: bez sesije i CSRF-a, JSON greške, throttle po IP-u
        Route::group([
            'prefix'     => 'api',
            'name'       => 'api.',
            'middleware' => [ThrottleRequests::with(120, 1, 'api-ip')],
        ], function () {
            $this->loadRoutes('routes/api.php');
        });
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
