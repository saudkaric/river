<?php

declare(strict_types=1);

namespace River\Core\Providers;

use River\Core\Application;

abstract class ServiceProvider
{
    public function __construct(protected Application $app) {}

    /** Samo bindinzi. Ovdje ne koristi druge servise. */
    public function register(): void {}

    /** Poziva se kad su svi provideri registrovani. */
    public function boot(): void {}
}
