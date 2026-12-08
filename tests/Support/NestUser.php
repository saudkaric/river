<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;
use River\Core\Database\Relations\HasMany;
use River\Core\Database\Relations\HasOne;

class NestUser extends Model
{
    protected ?string $table = 'nest_users';
    protected array $fillable = ['name'];

    public function posts(): HasMany
    {
        return $this->hasMany(NestPost::class, 'user_id');
    }

    public function profile(): HasOne
    {
        return $this->hasOne(NestProfile::class, 'user_id');
    }
}
