<?php

declare(strict_types=1);

namespace Database\Factories;

use River\Core\Database\Factory;

class UserFactory extends Factory
{
    private static ?string $hash = null;

    public function definition(): array
    {
        return [
            'name'     => $this->fake()->name(),
            'email'    => $this->fake()->email(),
            'password' => self::$hash ??= password_hash('password', PASSWORD_DEFAULT),   // bcrypt je spor: jednom po procesu
            'active'   => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
