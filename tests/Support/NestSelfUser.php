<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Relations\HasMany;

/** Relacija prema istoj tabeli (nest_users): whereHas() je ne podržava. */
class NestSelfUser extends NestUser
{
    public function friends(): HasMany
    {
        return $this->hasMany(NestUser::class, 'id');
    }
}
