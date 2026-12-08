<?php

declare(strict_types=1);

namespace River\Core\Database\Relations;

use River\Core\Database\Model;

class HasMany extends Relation
{
    public function __construct(
        Model $parent,
        string $related,
        protected string $foreignKey,
        protected string $localKey,
    ) {
        parent::__construct($parent, $related);
    }

    protected function addConstraints(): void
    {
        $key = $this->parent->getRawAttribute($this->localKey);

        // nesnimljen parent nema djece
        $key === null
            ? $this->query->whereIn($this->foreignKey, [])
            : $this->query->where($this->foreignKey, $key);
    }

    public function getResults(): mixed
    {
        return $this->query->get();
    }

    /** Pravi dijete sa popunjenim stranim ključem (zaobilazi $fillable samo za taj ključ). */
    public function create(array $attributes): Model
    {
        $model = new $this->relatedClass($attributes);
        $model->setAttribute($this->foreignKey, $this->parent->getRawAttribute($this->localKey));
        $model->save();

        return $model;
    }

    public function eagerLoad(array $models, string $name): void
    {
        $keys = $this->keys($models, $this->localKey);

        $results = $keys === []
            ? []
            : $this->relatedClass::query()->whereIn($this->foreignKey, $keys)->get();

        $grouped = [];
        foreach ($results as $result) {
            $grouped[(string) $result->getRawAttribute($this->foreignKey)][] = $result;
        }

        foreach ($models as $model) {
            $items = $grouped[(string) $model->getRawAttribute($this->localKey)] ?? [];
            $model->setRelation($name, $this->wrap($items));
        }
    }

    public function eagerCounts(array $models): array
    {
        $keys = $this->keys($models, $this->localKey);

        $counts = $keys === []
            ? []
            : array_count_values(array_map(
                'strval',
                $this->relatedClass::query()->whereIn($this->foreignKey, $keys)->pluck($this->foreignKey)
            ));

        return array_map(
            fn(Model $model) => $counts[(string) $model->getRawAttribute($this->localKey)] ?? 0,
            $models
        );
    }

    protected function wrap(array $items): mixed
    {
        return $items;
    }
}
