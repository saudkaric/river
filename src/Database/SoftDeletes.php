<?php

declare(strict_types=1);

namespace River\Core\Database;

/**
 * Za modele čija tabela ima deleted_at (u migraciji: $table->softDeletes()).
 *
 *   class Post extends Model { use SoftDeletes; }
 *
 *   $post->delete();            // samo upiše deleted_at
 *   Post::all();                // ne vraća obrisane
 *   Post::withTrashed()->get(); // sve
 *   Post::onlyTrashed()->get(); // samo obrisane
 *   $post->restore();
 *   $post->forceDelete();       // pravo brisanje
 */
trait SoftDeletes
{
    public function getDeletedAtColumn(): string
    {
        return 'deleted_at';
    }

    public function trashed(): bool
    {
        return ($this->attributes[$this->getDeletedAtColumn()] ?? null) !== null;
    }

    public function delete(): bool
    {
        if (!$this->exists) {
            return false;
        }

        $this->attributes[$this->getDeletedAtColumn()] = date('Y-m-d H:i:s');

        return $this->save();
    }

    public function restore(): bool
    {
        if (!$this->exists) {
            return false;
        }

        $this->attributes[$this->getDeletedAtColumn()] = null;

        return $this->save();
    }

    /** Pravo brisanje iz baze. */
    public function forceDelete(): bool
    {
        return parent::delete();
    }
}
