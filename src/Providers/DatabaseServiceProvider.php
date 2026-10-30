<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Database\Connection;

class DatabaseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Connection::class, function () {
            $config = $this->app->make(Config::class);
            $name = $config->get('database.default');

            return new Connection($config->get("database.connections.$name"));
        });
    }
}
