<?php

declare(strict_types=1);

namespace App\Models;

use River\Core\Database\Model;
use River\Core\Database\Relations\BelongsToMany;

class Role extends Model
{
    protected array $fillable = ['name'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
