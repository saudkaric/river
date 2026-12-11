<?php

declare(strict_types=1);

namespace River\Core\Database\Relations;

use River\Core\Database\Model;
use River\Core\Database\ModelQuery;

abstract class Relation
{
    protected ModelQuery $query;

    public function __construct(protected Model $parent, protected string $relatedClass)
    {
        $this->query = $relatedClass::query();
        $this->addConstraints();
    }

    abstract protected function addConstraints(): void;

    abstract public function getResults(): mixed;

    /**
     * Upit za has()/whereHas(): vezuje related tabelu za kolonu parent tabele (korelisani podupit).
     * Sam upit nema nikakav konkretan parent model.
     */
    abstract public function addExistenceConstraints(ModelQuery $query, string $parentTable): void;

    public function relatedQuery(): ModelQuery
    {
        return $this->relatedClass::query();
    }

    protected function relatedTable(): string
    {
        return (new $this->relatedClass())->table();
    }

    /** @param Model[] $models */
    abstract public function eagerLoad(array $models, string $name): void;

    /** @param Model[] $models  @return array unikatne vrijednosti ključa, bez null */
    protected function keys(array $models, string $key): array
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->getRawAttribute($key);

            if ($value !== null) {
                $keys[(string) $value] = $value;
            }
        }

        return array_values($keys);
    }

    /**
     * Za withCount(): lista brojeva, po jedan za svaki model (istim redoslijedom).
     * @param Model[] $models
     * @return int[]
     */
    public function eagerCounts(array $models): array
    {
        throw new \LogicException('withCount() is not supported for ' . static::class . '.');
    }

    /** where(), orderBy(), limit()... idu na query; relacija se vraća radi lančanja. */
    public function __call(string $name, array $args): mixed
    {
        $result = $this->query->$name(...$args);

        return $result === $this->query ? $this : $result;
    }
}
