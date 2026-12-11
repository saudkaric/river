<?php

declare(strict_types=1);

namespace River\Core\Database\Relations;

use River\Core\Database\DB;
use River\Core\Database\Model;
use River\Core\Database\ModelQuery;

class BelongsToMany extends Relation
{
    public function __construct(
        Model $parent,
        string $related,
        protected string $pivotTable,
        protected string $foreignPivotKey,   // kolona u pivotu koja pokazuje na parent
        protected string $relatedPivotKey,   // kolona u pivotu koja pokazuje na related
        protected string $parentKey = 'id',
        protected string $relatedKey = 'id',
    ) {
        parent::__construct($parent, $related);
    }

    protected function addConstraints(): void
    {
        $table = (new $this->relatedClass())->table();

        $this->query
            ->select("$table.*")
            ->join($this->pivotTable, "$table.{$this->relatedKey}", '=', "{$this->pivotTable}.{$this->relatedPivotKey}")
            ->where("{$this->pivotTable}.{$this->foreignPivotKey}", $this->parent->getRawAttribute($this->parentKey));
    }

    public function getResults(): mixed
    {
        return $this->query->get();
    }

    public function addExistenceConstraints(ModelQuery $query, string $parentTable): void
    {
        $query
            ->join($this->pivotTable, $this->relatedTable() . '.' . $this->relatedKey, '=', $this->pivotTable . '.' . $this->relatedPivotKey)
            ->whereColumn($this->pivotTable . '.' . $this->foreignPivotKey, '=', $parentTable . '.' . $this->parentKey);
    }

    public function attach(int|string|array $ids): void
    {
        $rows = [];

        foreach ((array) $ids as $id) {
            $rows[] = [
                $this->foreignPivotKey => $this->parent->getRawAttribute($this->parentKey),
                $this->relatedPivotKey => $id,
            ];
        }

        if ($rows) {
            DB::table($this->pivotTable)->insert($rows);
        }
    }

    /** detach() skida sve, detach([1, 2]) samo navedene. */
    public function detach(int|string|array|null $ids = null): int
    {
        $query = DB::table($this->pivotTable)
            ->where($this->foreignPivotKey, $this->parent->getRawAttribute($this->parentKey));

        if ($ids !== null) {
            $query->whereIn($this->relatedPivotKey, (array) $ids);
        }

        return $query->delete();
    }

    /** Ostavlja tačno navedene id-jeve: dodaje fale, skida višak. */
    public function sync(array $ids): void
    {
        $current = array_map('strval', DB::table($this->pivotTable)
            ->where($this->foreignPivotKey, $this->parent->getRawAttribute($this->parentKey))
            ->pluck($this->relatedPivotKey));

        $wanted = array_map('strval', $ids);

        $detach = array_values(array_diff($current, $wanted));
        $attach = array_values(array_diff($wanted, $current));

        if ($detach) {
            $this->detach($detach);
        }

        if ($attach) {
            $this->attach($attach);
        }
    }

    /** Jedan upit: pivot join related, group by pivot kolonu roditelja (related soft delete scope ostaje). */
    public function eagerCounts(array $models): array
    {
        $keys = $this->keys($models, $this->parentKey);

        $rows = [];

        if ($keys !== []) {
            $pivot = $this->pivotTable;
            $relatedTable = (new $this->relatedClass())->table();

            $rows = $this->relatedClass::query()->toBase()
                ->join($pivot, "$pivot.{$this->relatedPivotKey}", '=', "$relatedTable.{$this->relatedKey}")
                ->select("$pivot.{$this->foreignPivotKey} as parent_key", 'count(*) as aggregate')
                ->whereIn("$pivot.{$this->foreignPivotKey}", $keys)
                ->groupBy("$pivot.{$this->foreignPivotKey}")
                ->get();
        }

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['parent_key']] = (int) $row['aggregate'];
        }

        return array_map(
            fn(Model $model) => $counts[(string) $model->getRawAttribute($this->parentKey)] ?? 0,
            $models
        );
    }

    public function eagerLoad(array $models, string $name): void
    {
        $keys = $this->keys($models, $this->parentKey);

        $pivotRows = $keys === []
            ? []
            : DB::table($this->pivotTable)->whereIn($this->foreignPivotKey, $keys)->get();

        $relatedIds = array_values(array_unique(array_column($pivotRows, $this->relatedPivotKey)));

        $related = $relatedIds === []
            ? []
            : $this->relatedClass::query()->whereIn($this->relatedKey, $relatedIds)->get();

        $byId = [];
        foreach ($related as $item) {
            $byId[(string) $item->getRawAttribute($this->relatedKey)] = $item;
        }

        $grouped = [];
        foreach ($pivotRows as $row) {
            $item = $byId[(string) $row[$this->relatedPivotKey]] ?? null;

            if ($item !== null) {
                $grouped[(string) $row[$this->foreignPivotKey]][] = $item;
            }
        }

        foreach ($models as $model) {
            $model->setRelation($name, $grouped[(string) $model->getRawAttribute($this->parentKey)] ?? []);
        }
    }
}
