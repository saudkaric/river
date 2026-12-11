<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;

/** Model za testove koji ne diraju bazu (npr. isDirty). */
class PlainModel extends Model
{
    protected ?string $table = 'plain_models';
    protected array $fillable = ['name', 'email'];
}
