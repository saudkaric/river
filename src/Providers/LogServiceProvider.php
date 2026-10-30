<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Log\Logger;

class LogServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Logger::class, function () {
            $config = $this->app->make(Config::class);

            return new Logger(
                (string) $config->get('logging.path'),
                (string) $config->get('logging.level', 'debug'),
                (string) $config->get('app.env', 'production'),
            );
        });
    }
}
