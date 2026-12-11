<?php

declare(strict_types=1);

namespace App\Models;

use River\Core\Database\HasFactory;
use River\Core\Database\Model;
use River\Core\Database\Relations\BelongsTo;

class Post extends Model
{
    use HasFactory;

    protected array $fillable = ['title', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
