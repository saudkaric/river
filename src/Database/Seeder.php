<?php

declare(strict_types=1);

namespace River\Core\Database;

abstract class Seeder
{
    abstract public function run(): void;

    /** $this->call(UserSeeder::class) ili $this->call([A::class, B::class]) */
    public function call(string|array $classes): void
    {
        foreach ((array) $classes as $class) {
            app($class)->run();
        }
    }
}
