<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use River\Core\Database\Seeder;

class PostSeeder extends Seeder
{
    public function run(): void
    {
        foreach (array_slice(User::all(), 0, 5) as $user) {
            foreach ([1, 2] as $n) {
                $user->posts()->create([
                    'title' => "Post {$n} by {$user->name}",
                    'body'  => 'Lorem ipsum dolor sit amet.',
                ]);
            }
        }
    }
}
