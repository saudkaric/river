<?php

declare(strict_types=1);

namespace River\Core\Database\Relations;

use River\Core\Database\Model;
use River\Core\Database\ModelQuery;

class BelongsTo extends Relation
{
    public function __construct(
        Model $parent,
        string $related,
        protected string $foreignKey,
        protected string $ownerKey,
    ) {
        parent::__construct($parent, $related);
    }

    protected function addConstraints(): void
    {
        $key = $this->parent->getRawAttribute($this->foreignKey);

        $key === null
            ? $this->query->whereIn($this->ownerKey, [])
            : $this->query->where($this->ownerKey, $key);
    }

    public function getResults(): mixed
    {
        return $this->query->first();
    }

    public function addExistenceConstraints(ModelQuery $query, string $parentTable): void
    {
        $query->whereColumn($this->relatedTable() . '.' . $this->ownerKey, '=', $parentTable . '.' . $this->foreignKey);
    }

    public function eagerLoad(array $models, string $name): void
    {
        $keys = $this->keys($models, $this->foreignKey);

        $results = $keys === []
            ? []
            : $this->relatedClass::query()->whereIn($this->ownerKey, $keys)->get();

        $byOwner = [];
        foreach ($results as $result) {
            $byOwner[(string) $result->getRawAttribute($this->ownerKey)] = $result;
        }

        foreach ($models as $model) {
            $model->setRelation($name, $byOwner[(string) $model->getRawAttribute($this->foreignKey)] ?? null);
        }
    }
}
