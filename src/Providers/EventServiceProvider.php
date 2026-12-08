<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Config\Config;
use River\Core\Events\Dispatcher;

class EventServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Dispatcher::class, fn() => new Dispatcher($this->app));
    }

    /** config/events.php: 'listen' => [Event::class => [Listener::class]], 'observers' => [Model::class => Observer::class] */
    public function boot(): void
    {
        $config = $this->app->make(Config::class);
        $dispatcher = $this->app->make(Dispatcher::class);

        foreach ((array) $config->get('events.listen', []) as $event => $listeners) {
            foreach ((array) $listeners as $listener) {
                $dispatcher->listen($event, $listener);
            }
        }

        foreach ((array) $config->get('events.observers', []) as $model => $observers) {
            foreach ((array) $observers as $observer) {
                $model::observe($observer);
            }
        }
    }
}
