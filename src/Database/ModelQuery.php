<?php

declare(strict_types=1);

namespace River\Core\Database;

use InvalidArgumentException;

class ModelQuery
{
    private QueryBuilder $builder;
    private array $eager = [];

    public function __construct(private Model $model)
    {
        $this->builder = DB::table($model->table());
    }

    /** with('posts', 'roles') ili with(['posts', 'roles']) */
    public function with(string|array ...$relations): static
    {
        foreach ($relations as $relation) {
            foreach ((array) $relation as $name) {
                $this->eager[] = $name;
            }
        }

        return $this;
    }

    /** @return Model[] */
    public function get(): array
    {
        $models = array_map(fn(array $row) => $this->model->newFromRow($row), $this->builder->get());

        return $this->eagerLoad($models);
    }

    public function first(): ?Model
    {
        $row = $this->builder->first();

        return $row === null ? null : $this->eagerLoad([$this->model->newFromRow($row)])[0];
    }

    public function find(int|string $id): ?Model
    {
        $row = $this->builder->find($id, $this->model->primaryKey());

        return $row === null ? null : $this->eagerLoad([$this->model->newFromRow($row)])[0];
    }

    private function eagerLoad(array $models): array
    {
        if ($models === []) {
            return $models;
        }

        foreach (array_unique($this->eager) as $name) {
            if (!$this->model->isRelationMethod($name)) {
                throw new InvalidArgumentException("Relation [$name] is not defined on " . $this->model::class . '.');
            }

            $this->model->$name()->eagerLoad($models, $name);
        }

        return $models;
    }

    /** Sve ostalo ide na QueryBuilder (where, orderBy, count, pluck, update, delete...). */
    public function __call(string $name, array $args): mixed
    {
        $result = $this->builder->$name(...$args);

        return $result === $this->builder ? $this : $result;
    }
}
