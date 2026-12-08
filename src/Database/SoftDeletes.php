<?php

declare(strict_types=1);

namespace River\Core\Database;

/**
 * Za modele čija tabela ima deleted_at (u migraciji: $table->softDeletes()).
 *
 *   class Post extends Model { use SoftDeletes; }
 *
 *   $post->delete();            // samo upiše deleted_at (events: deleting, deleted)
 *   Post::all();                // ne vraća obrisane
 *   Post::withTrashed()->get(); // sve
 *   Post::onlyTrashed()->get(); // samo obrisane
 *   $post->restore();           // events: restoring, restored
 *   $post->forceDelete();       // pravo brisanje (events: deleting, deleted)
 */
trait SoftDeletes
{
    public static function restoring(mixed $listener): void { static::registerModelEvent('restoring', $listener); }
    public static function restored(mixed $listener): void  { static::registerModelEvent('restored', $listener); }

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

        if (!$this->fireModelEvent('deleting')) {
            return false;
        }

        $this->writeDeletedAt(date('Y-m-d H:i:s'));

        $this->fireModelEvent('deleted');

        return true;
    }

    public function restore(): bool
    {
        if (!$this->exists) {
            return false;
        }

        if (!$this->fireModelEvent('restoring')) {
            return false;
        }

        $this->writeDeletedAt(null);

        $this->fireModelEvent('restored');

        return true;
    }

    /** Pravo brisanje iz baze. */
    public function forceDelete(): bool
    {
        return parent::delete();
    }

    /** Upisuje samo deleted_at (i updated_at) direktno; ostale nesnimljene izmjene ostaju izmjene. */
    private function writeDeletedAt(?string $value): void
    {
        $values = [$this->getDeletedAtColumn() => $value];

        if ($this->timestamps) {
            $values['updated_at'] = date('Y-m-d H:i:s');
        }

        DB::table($this->table())
            ->where($this->primaryKey, $this->attributes[$this->primaryKey])
            ->update($values);

        foreach ($values as $key => $v) {
            $this->attributes[$key] = $this->original[$key] = $v;
        }
    }
}
