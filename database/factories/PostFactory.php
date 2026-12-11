<?php

declare(strict_types=1);

namespace Database\Factories;

use River\Core\Database\Factory;

class PostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => UserFactory::new(),
            'title'   => $this->fake()->sentence(5),
            'body'    => $this->fake()->paragraph(),
        ];
    }
}
