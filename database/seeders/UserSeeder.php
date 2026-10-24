<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use River\Core\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $hash = password_hash('password', PASSWORD_DEFAULT);

        $emails = ['saud@river.test' => 'Saud'];

        for ($i = 1; $i <= 24; $i++) {
            $emails["user{$i}@river.test"] = "User {$i}";
        }

        foreach ($emails as $email => $name) {
            if (!User::where('email', $email)->exists()) {
                User::create(['name' => $name, 'email' => $email, 'password' => $hash]);
            }
        }
    }
}
