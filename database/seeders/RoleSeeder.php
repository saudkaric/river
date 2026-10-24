<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use River\Core\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['admin', 'editor'] as $name) {
            if (!Role::where('name', $name)->exists()) {
                Role::create(['name' => $name]);
            }
        }

        $ids = Role::whereIn('name', ['admin', 'editor'])->pluck('id');

        User::where('email', 'saud@river.test')->first()?->roles()->sync($ids);
    }
}
