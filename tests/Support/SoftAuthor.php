<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;
use River\Core\Database\Relations\HasMany;

/** Model BEZ soft deletes (kontrola da obično brisanje i dalje briše). */
class SoftAuthor extends Model
{
    protected ?string $table = 'soft_authors';

    protected array $fillable = ['name'];

    public function articles(): HasMany
    {
        return $this->hasMany(SoftArticle::class, 'author_id');
    }
}
