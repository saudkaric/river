<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;
use River\Core\Database\Relations\BelongsTo;
use River\Core\Database\Relations\BelongsToMany;
use River\Core\Database\Relations\HasMany;

class NestPost extends Model
{
    protected ?string $table = 'nest_posts';
    protected array $fillable = ['user_id', 'title'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(NestUser::class, 'user_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(NestComment::class, 'post_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(NestTag::class, 'nest_post_tag', 'post_id', 'tag_id');
    }
}
