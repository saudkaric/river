<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;

class NestProfile extends Model
{
    protected ?string $table = 'nest_profiles';
    protected array $fillable = ['user_id', 'bio'];
}
