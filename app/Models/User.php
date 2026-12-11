<?php

declare(strict_types=1);

namespace App\Models;

use River\Core\Database\HasFactory;
use River\Core\Database\Model;
use River\Core\Database\Relations\BelongsToMany;
use River\Core\Database\Relations\HasMany;

class User extends Model
{
    use HasFactory;

    // Za drugo ime tabele se koristi: protected ?string $table = 'moja_tabela';

    protected array $fillable = ['name', 'email', 'password', 'active'];

    protected array $hidden = ['password'];

    protected array $casts = ['active' => 'bool'];

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }
}
