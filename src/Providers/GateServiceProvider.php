<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Auth\AuthManager;
use River\Core\Auth\Gate;
use River\Core\Config\Config;

class GateServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Gate::class, function () {
            $gate = new Gate($this->app, fn() => $this->app->make(AuthManager::class)->user());

            // config/auth.php: 'policies' => [Note::class => NotePolicy::class]
            foreach ((array) $this->app->make(Config::class)->get('auth.policies', []) as $model => $policy) {
                $gate->policy($model, $policy);
            }

            return $gate;
        });
    }
}
