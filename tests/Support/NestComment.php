<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Database\Model;
use River\Core\Database\Relations\BelongsTo;
use River\Core\Database\SoftDeletes;

class NestComment extends Model
{
    use SoftDeletes;

    protected ?string $table = 'nest_comments';
    protected array $fillable = ['post_id', 'author_id', 'body'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(NestUser::class, 'author_id');
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(NestPost::class, 'post_id');
    }
}
