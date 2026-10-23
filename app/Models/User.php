<?php

declare(strict_types=1);

namespace App\Models;

use River\Core\Database\Model;

class User extends Model
{
    // Za drugo ime tabele se koristi: protected ?string $table = 'moja_tabela';

    protected array $fillable = ['name', 'email', 'password', 'active'];

    protected array $hidden = ['password'];

    protected array $casts = ['active' => 'bool'];
}
