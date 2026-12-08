<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;
use River\Core\Database\SoftDeletes;

class SoftArticle extends Model
{
    use SoftDeletes;

    protected ?string $table = 'soft_articles';

    protected array $fillable = ['title', 'author_id'];
}
