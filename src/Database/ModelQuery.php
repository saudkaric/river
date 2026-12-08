<?php

declare(strict_types=1);

namespace River\Core\Database;

use InvalidArgumentException;
use River\Core\Pagination\Paginator;

class ModelQuery
{
    /** Metode koje samo grade upit; sve ostalo se izvršava i prolazi kroz soft delete scope. */
    private const CHAIN = [
        'select', 'join', 'leftJoin', 'where', 'orWhere', 'whereIn', 'whereNotIn',
        'whereNull', 'whereNotNull', 'orderBy', 'latest', 'limit', 'offset',
    ];

    private QueryBuilder $builder;
    private array $eager = [];

    /** without = bez obrisanih (default), with = svi, only = samo obrisani */
    private string $trashed = 'without';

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

    // ---------- soft deletes ----------

    public function withTrashed(): static
    {
        $this->trashed = 'with';

        return $this;
    }

    public function onlyTrashed(): static
    {
        $this->trashed = 'only';

        return $this;
    }

    public function withoutTrashed(): static
    {
        $this->trashed = 'without';

        return $this;
    }

    private function softDeletes(): bool
    {
        return method_exists($this->model, 'getDeletedAtColumn');
    }

    private function deletedAtColumn(): string
    {
        return $this->model->getDeletedAtColumn();
    }

    /** Kopija upita sa primijenjenim soft delete scope-om (original ostaje netaknut). */
    private function scoped(?string $mode = null): QueryBuilder
    {
        $builder = clone $this->builder;
        $mode ??= $this->trashed;

        if ($this->softDeletes() && $mode !== 'with') {
            $builder->andScope($this->model->table() . '.' . $this->deletedAtColumn(), $mode === 'only');
        }

        return $builder;
    }

    /** Za soft delete modele: označi redove kao obrisane. Inače pravo brisanje. */
    public function delete(): int
    {
        if (!$this->softDeletes()) {
            return $this->builder->delete();
        }

        return $this->scoped()->update([$this->deletedAtColumn() => date('Y-m-d H:i:s')]);
    }

    /** Pravo brisanje, i za soft delete modele. */
    public function forceDelete(): int
    {
        return $this->scoped()->delete();
    }

    /** Vraća obrisane redove (radi samo nad obrisanima). */
    public function restore(): int
    {
        return $this->scoped('only')->update([$this->deletedAtColumn() => null]);
    }

    // ---------- čitanje ----------

    /** @return Model[] */
    public function get(): array
    {
        $models = array_map(fn(array $row) => $this->model->newFromRow($row), $this->scoped()->get());

        return $this->eagerLoad($models);
    }

    public function first(): ?Model
    {
        $row = $this->scoped()->first();

        return $row === null ? null : $this->eagerLoad([$this->model->newFromRow($row)])[0];
    }

    public function find(int|string $id): ?Model
    {
        $row = $this->scoped()->find($id, $this->model->primaryKey());

        return $row === null ? null : $this->eagerLoad([$this->model->newFromRow($row)])[0];
    }

    public function paginate(int $perPage = 15, ?int $page = null): Paginator
    {
        $paginator = $this->scoped()->paginate($perPage, $page);

        $models = array_map(fn(array $row) => $this->model->newFromRow($row), $paginator->items());

        return $paginator->withItems($this->eagerLoad($models));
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

    /** where, orderBy... grade upit; count, pluck, update, toSql... se izvršavaju sa scope-om. */
    public function __call(string $name, array $args): mixed
    {
        if (in_array($name, self::CHAIN, true)) {
            $this->builder->$name(...$args);

            return $this;
        }

        return $this->scoped()->$name(...$args);
    }
}
