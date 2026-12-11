<?php

declare(strict_types=1);

namespace River\Core\Database\Relations;

use River\Core\Database\Model;
use River\Core\Database\ModelQuery;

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

    public function addExistenceConstraints(ModelQuery $query, string $parentTable): void
    {
        $query->whereColumn($this->relatedTable() . '.' . $this->foreignKey, '=', $parentTable . '.' . $this->localKey);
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

    /** Jedan upit: select fk, count(*) ... group by fk (broji samo ono što related model "vidi", npr. bez soft deleted). */
    public function eagerCounts(array $models): array
    {
        $keys = $this->keys($models, $this->localKey);

        $rows = $keys === []
            ? []
            : $this->relatedClass::query()->toBase()
                ->select($this->foreignKey, 'count(*) as aggregate')
                ->whereIn($this->foreignKey, $keys)
                ->groupBy($this->foreignKey)
                ->get();

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row[$this->foreignKey]] = (int) $row['aggregate'];
        }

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
