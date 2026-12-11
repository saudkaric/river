<?php

declare(strict_types=1);

namespace River\Core\Database;

use Closure;
use InvalidArgumentException;
use LogicException;
use River\Core\Pagination\Paginator;

class ModelQuery
{
    /** Metode koje samo grade upit; sve ostalo se izvršava i prolazi kroz soft delete scope. */
    private const CHAIN = [
        'select', 'join', 'leftJoin', 'where', 'orWhere', 'whereIn', 'whereNotIn',
        'whereNull', 'whereNotNull', 'whereColumn', 'whereExists', 'groupWheres', 'orderBy', 'latest', 'limit', 'offset', 'groupBy', 'having', 'orHaving',
    ];

    private QueryBuilder $builder;
    private array $eager = [];
    private array $counts = [];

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

    /** withCount('posts') ili withCount(['posts', 'roles']) => $model->posts_count */
    public function withCount(string|array ...$relations): static
    {
        foreach ($relations as $relation) {
            foreach ((array) $relation as $name) {
                $this->counts[] = $name;
            }
        }

        return $this;
    }

    // ---------- postojanje relacije ----------

    /** Samo modeli koji imaju bar jedan related red: Note::has('tasks'). */
    public function has(string $relation): static
    {
        return $this->whereHas($relation);
    }

    public function doesntHave(string $relation): static
    {
        return $this->whereDoesntHave($relation);
    }

    /**
     * Note::whereHas('tasks', fn($q) => $q->where('priority', 'high'))
     * Related soft delete scope se poštuje (obrisani related redovi se ne računaju).
     * Ne radi za relaciju prema istoj tabeli (nema aliasa).
     */
    public function whereHas(string $relation, ?Closure $callback = null): static
    {
        return $this->addExistence($relation, $callback, false);
    }

    public function whereDoesntHave(string $relation, ?Closure $callback = null): static
    {
        return $this->addExistence($relation, $callback, true);
    }

    private function addExistence(string $name, ?Closure $callback, bool $not): static
    {
        if (!$this->model->isRelationMethod($name)) {
            throw new InvalidArgumentException("Relation [$name] is not defined on " . $this->model::class . '.');
        }

        $relation = $this->model->$name();
        $related = $relation->relatedQuery();

        if ($related->model->table() === $this->model->table()) {
            throw new LogicException("whereHas() does not support relations to the same table [$name].");
        }

        if ($callback !== null) {
            $callback($related);
            $related->groupWheres();   // korisnikov orWhere ne smije "iscuriti" iz korelacije
        }

        $relation->addExistenceConstraints($related, $this->model->table());

        $this->builder->whereExists($related->toBase(), $not);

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

    /** Sirovi QueryBuilder (redovi kao nizovi, ne modeli) sa soft delete scope-om; za agregate i withCount. */
    public function toBase(): QueryBuilder
    {
        return $this->scoped();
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

        if ($this->eager !== []) {
            self::loadInto($models, $this->eager);
        }

        foreach (array_unique($this->counts) as $name) {
            if (!$this->model->isRelationMethod($name)) {
                throw new InvalidArgumentException("Relation [$name] is not defined on " . $this->model::class . '.');
            }

            $counts = $models[0]->$name()->eagerCounts($models);

            foreach ($models as $i => $model) {
                $model->setCount($name, $counts[$i]);
            }
        }

        return $models;
    }

    /**
     * Eager load sa podrškom za ugniježđene relacije: ['posts', 'posts.comments.author'].
     * Svaki nivo je jedan upit, bez obzira na broj modela.
     *
     * @param Model[] $models  isti tip modela
     * @param string[] $names
     */
    public static function loadInto(array $models, array $names): void
    {
        if ($models === []) {
            return;
        }

        $tree = [];

        foreach (array_unique($names) as $name) {
            [$first, $rest] = array_pad(explode('.', $name, 2), 2, null);

            $tree[$first] ??= [];

            if ($rest !== null) {
                $tree[$first][] = $rest;
            }
        }

        foreach ($tree as $relation => $nested) {
            $relation = (string) $relation;

            if (!$models[0]->isRelationMethod($relation)) {
                throw new InvalidArgumentException("Relation [$relation] is not defined on " . $models[0]::class . '.');
            }

            $models[0]->$relation()->eagerLoad($models, $relation);

            if ($nested === []) {
                continue;
            }

            $children = [];

            foreach ($models as $model) {
                $loaded = $model->$relation;

                if ($loaded instanceof Model) {
                    $children[] = $loaded;
                } elseif (is_array($loaded)) {
                    array_push($children, ...$loaded);
                }
            }

            self::loadInto($children, $nested);
        }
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
