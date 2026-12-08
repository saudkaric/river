<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;

class NestTag extends Model
{
    protected ?string $table = 'nest_tags';
    protected bool $timestamps = false;
    protected array $fillable = ['name'];
}
