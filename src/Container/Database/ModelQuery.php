<?php

declare(strict_types=1);

namespace River\Core\Database;

class ModelQuery
{
    private QueryBuilder $builder;

    public function __construct(private Model $model)
    {
        $this->builder = DB::table($model->table());
    }

    /** @return Model[] */
    public function get(): array
    {
        return array_map(fn(array $row) => $this->model->newFromRow($row), $this->builder->get());
    }

    public function first(): ?Model
    {
        $row = $this->builder->first();

        return $row === null ? null : $this->model->newFromRow($row);
    }

    public function find(int|string $id): ?Model
    {
        $row = $this->builder->find($id, $this->model->primaryKey());

        return $row === null ? null : $this->model->newFromRow($row);
    }

    /** Sve ostalo ide na QueryBuilder (where, orderBy, count, pluck, update, delete...). */
    public function __call(string $name, array $args): mixed
    {
        $result = $this->builder->$name(...$args);

        return $result === $this->builder ? $this : $result;
    }
}
