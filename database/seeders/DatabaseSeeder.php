<?php

declare(strict_types=1);

namespace Database\Seeders;

use River\Core\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            RoleSeeder::class,
            PostSeeder::class,
        ]);
    }
}
