<?php

declare(strict_types=1);

namespace River\Core\Database;

use Closure;
use InvalidArgumentException;
use LogicException;
use River\Core\Pagination\Paginator;

class QueryBuilder
{
    private const OPERATORS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'like', 'not like'];

    private array $columns = ['*'];
    private array $joins = [];
    private array $wheres = [];
    private array $groups = [];
    private array $havings = [];
    private array $orders = [];
    private ?int $limit = null;
    private ?int $offset = null;
    private ?string $aggregate = null;

    public function __construct(private Connection $connection, private string $table) {}

    // ---------- gradnja upita ----------

    public function select(string ...$columns): static
    {
        $this->columns = $columns ?: ['*'];

        return $this;
    }

    public function join(string $table, string $first, string $operator, string $second, string $type = 'inner'): static
    {
        if (!in_array($type, ['inner', 'left', 'right'], true)) {
            throw new InvalidArgumentException("Invalid join type [$type].");
        }

        $this->joins[] = compact('table', 'first', 'operator', 'second', 'type');

        return $this;
    }

    public function leftJoin(string $table, string $first, string $operator, string $second): static
    {
        return $this->join($table, $first, $operator, $second, 'left');
    }

    public function where(string|Closure $column, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$value, $operator] = [$operator, '='];
        }

        return $this->addWhere($column, $operator, $value, 'and');
    }

    public function orWhere(string|Closure $column, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$value, $operator] = [$operator, '='];
        }

        return $this->addWhere($column, $operator, $value, 'or');
    }

    public function whereIn(string $column, array $values, bool $not = false): static
    {
        $this->wheres[] = ['type' => 'in', 'column' => $column, 'values' => array_values($values), 'not' => $not, 'boolean' => 'and'];

        return $this;
    }

    public function whereNotIn(string $column, array $values): static
    {
        return $this->whereIn($column, $values, true);
    }

    public function whereNull(string $column): static
    {
        return $this->addNull($column, false, 'and');
    }

    public function whereNotNull(string $column): static
    {
        return $this->addNull($column, true, 'and');
    }

    /** Poredi dvije kolone (a ne kolonu i vrijednost): whereColumn('posts.user_id', '=', 'users.id'). */
    public function whereColumn(string $first, string $operator, string $second): static
    {
        $this->wheres[] = [
            'type' => 'column', 'first' => $first, 'operator' => $this->joinOperator($operator), 'second' => $second, 'boolean' => 'and',
        ];

        return $this;
    }

    /** where exists (select ...). Podupit se kompajlira sa vlastitim bindinzima. */
    public function whereExists(self $query, bool $not = false): static
    {
        $this->wheres[] = ['type' => 'exists', 'query' => $query, 'not' => $not, 'boolean' => 'and'];

        return $this;
    }

    /** Dosadašnji where-ovi idu u zagradu, da se na njih može sigurno AND-ovati (bez da orWhere "iscuri"). */
    public function groupWheres(): static
    {
        if ($this->wheres !== []) {
            $nested = new static($this->connection, $this->table);
            $nested->wheres = $this->wheres;

            $this->wheres = [['type' => 'nested', 'query' => $nested, 'boolean' => 'and']];
        }

        return $this;
    }

    /** Koristi ga soft delete scope: where-ovi u zagradu, pa AND uslov na koloni. */
    public function andScope(string $column, bool $not = false): static
    {
        return $this->groupWheres()->addNull($column, $not, 'and');
    }

    /** groupBy('user_id') ili groupBy('user_id', 'status') */
    public function groupBy(string ...$columns): static
    {
        array_push($this->groups, ...$columns);

        return $this;
    }

    /**
     * having('posts_count', '>', 1) ili having('count(*)', '>=', 3); alias iz select-a ili agregat
     * (count, sum, avg, min, max). Dvije vrijednosti znače "=".
     */
    public function having(string $column, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$value, $operator] = [$operator, '='];
        }

        return $this->addHaving($column, $operator, $value, 'and');
    }

    public function orHaving(string $column, mixed $operator = null, mixed $value = null): static
    {
        if (func_num_args() === 2) {
            [$value, $operator] = [$operator, '='];
        }

        return $this->addHaving($column, $operator, $value, 'or');
    }

    public function orderBy(string $column, string $direction = 'asc'): static
    {
        $direction = strtolower($direction);

        if (!in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException("Invalid order direction [$direction].");
        }

        $this->orders[] = [$column, $direction];

        return $this;
    }

    public function latest(string $column = 'id'): static
    {
        return $this->orderBy($column, 'desc');
    }

    public function limit(int $limit): static
    {
        $this->limit = $limit;

        return $this;
    }

    public function offset(int $offset): static
    {
        $this->offset = $offset;

        return $this;
    }

    // ---------- čitanje ----------

    public function get(): array
    {
        $bindings = [];
        $sql = $this->compileSelect($bindings);

        return $this->connection->select($sql, $bindings);
    }

    public function first(): ?array
    {
        return (clone $this)->limit(1)->get()[0] ?? null;
    }

    public function find(int|string $id, string $key = 'id'): ?array
    {
        return (clone $this)->where($key, $id)->first();
    }

    public function value(string $column): mixed
    {
        $row = (clone $this)->select($column)->first();

        return $row === null ? null : reset($row);
    }

    public function pluck(string $column): array
    {
        $key = substr(strrchr('.' . $column, '.'), 1);

        return array_column((clone $this)->select($column)->get(), $key);
    }

    public function count(string $column = '*'): int
    {
        return (int) $this->runAggregate('count', $column);
    }

    public function sum(string $column): mixed { return $this->runAggregate('sum', $column); }
    public function avg(string $column): mixed { return $this->runAggregate('avg', $column); }
    public function min(string $column): mixed { return $this->runAggregate('min', $column); }
    public function max(string $column): mixed { return $this->runAggregate('max', $column); }

    public function exists(): bool
    {
        return $this->count() > 0;
    }

    public function paginate(int $perPage = 15, ?int $page = null): Paginator
    {
        $perPage = max(1, $perPage);
        $page = max(1, $page ?? Paginator::currentPageFromRequest());

        $total = $this->count();
        $items = $total === 0
            ? []
            : (clone $this)->limit($perPage)->offset(($page - 1) * $perPage)->get();

        return Paginator::make($items, $total, $perPage, $page);
    }

    // ---------- pisanje ----------

    /** Jedan red (['a' => 1]) ili više redova ([['a' => 1], ['a' => 2]]). */
    public function insert(array $values): bool
    {
        if ($values === []) {
            return true;
        }

        $rows = array_is_list($values) ? $values : [$values];
        $columns = array_keys($rows[0]);

        $placeholders = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';

        $sql = 'insert into ' . $this->wrap($this->table)
            . ' (' . implode(', ', array_map(fn($c) => $this->wrap($c), $columns)) . ')'
            . ' values ' . implode(', ', array_fill(0, count($rows), $placeholders));

        $bindings = [];
        foreach ($rows as $row) {
            foreach ($columns as $column) {
                $bindings[] = $row[$column] ?? null;
            }
        }

        $this->connection->statement($sql, $bindings);

        return true;
    }

    public function insertGetId(array $values): int|string
    {
        $this->insert($values);

        $id = $this->connection->lastInsertId();

        return is_numeric($id) ? (int) $id : $id;
    }

    public function update(array $values): int
    {
        $sets = [];
        $bindings = [];

        foreach ($values as $column => $value) {
            $sets[] = $this->wrap($column) . ' = ?';
            $bindings[] = $value;
        }

        $sql = 'update ' . $this->wrap($this->table) . ' set ' . implode(', ', $sets);
        $sql .= $this->whereSql($bindings);

        return $this->connection->statement($sql, $bindings);
    }

    public function delete(): int
    {
        $bindings = [];
        $sql = 'delete from ' . $this->wrap($this->table) . $this->whereSql($bindings);

        return $this->connection->statement($sql, $bindings);
    }

    // ---------- debug ----------

    public function toSql(): string
    {
        $bindings = [];

        return $this->compileSelect($bindings);
    }

    // ---------- interno ----------

    private function addWhere(string|Closure $column, mixed $operator, mixed $value, string $boolean): static
    {
        if ($column instanceof Closure) {
            $nested = new static($this->connection, $this->table);
            $column($nested);

            $this->wheres[] = ['type' => 'nested', 'query' => $nested, 'boolean' => $boolean];

            return $this;
        }

        $operator = strtolower((string) $operator);

        if (!in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Invalid operator [$operator].");
        }

        if ($value === null) {
            return match ($operator) {
                '='          => $this->addNull($column, false, $boolean),
                '!=', '<>'   => $this->addNull($column, true, $boolean),
                default      => throw new InvalidArgumentException("Operator [$operator] cannot be used with null."),
            };
        }

        $this->wheres[] = compact('column', 'operator', 'value', 'boolean') + ['type' => 'basic'];

        return $this;
    }

    private function addHaving(string $column, mixed $operator, mixed $value, string $boolean): static
    {
        $operator = strtolower((string) $operator);

        if (!in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Invalid operator [$operator].");
        }

        if ($value === null) {
            throw new InvalidArgumentException('having() does not support null values.');
        }

        $this->wrap($column);   // odmah odbij nevažeći identifikator

        $this->havings[] = compact('column', 'operator', 'value', 'boolean');

        return $this;
    }

    private function addNull(string $column, bool $not, string $boolean): static
    {
        $this->wheres[] = ['type' => 'null', 'column' => $column, 'not' => $not, 'boolean' => $boolean];

        return $this;
    }

    private function runAggregate(string $function, string $column): mixed
    {
        if ($this->groups !== [] || $this->havings !== []) {
            if ($function !== 'count') {
                throw new LogicException("$function() cannot be combined with groupBy()/having().");
            }

            return $this->countGroups();
        }

        $clone = clone $this;
        $clone->aggregate = $function . '(' . $this->wrap($column) . ') as aggregate';
        $clone->orders = [];

        $bindings = [];
        $row = $this->connection->selectOne($clone->compileSelect($bindings), $bindings);

        return $row['aggregate'] ?? null;
    }

    /** count() nad grupisanim upitom = broj grupa (podupit), pa radi i paginate(). */
    private function countGroups(): int
    {
        $inner = clone $this;
        $inner->orders = [];
        $inner->limit = null;
        $inner->offset = null;

        if ($inner->columns === ['*'] && $inner->groups !== []) {
            $inner->columns = $inner->groups;
        }

        $bindings = [];
        $sql = 'select count(*) as aggregate from (' . $inner->compileSelect($bindings) . ') as ' . $this->wrap('grouped');

        return (int) ($this->connection->selectOne($sql, $bindings)['aggregate'] ?? 0);
    }

    private function compileSelect(array &$bindings): string
    {
        $columns = $this->aggregate ?? implode(', ', array_map(fn($c) => $this->wrap($c), $this->columns));

        $sql = 'select ' . $columns . ' from ' . $this->wrap($this->table);

        foreach ($this->joins as $j) {
            $sql .= ' ' . $j['type'] . ' join ' . $this->wrap($j['table'])
                . ' on ' . $this->wrap($j['first']) . ' ' . $this->joinOperator($j['operator']) . ' ' . $this->wrap($j['second']);
        }

        $sql .= $this->whereSql($bindings);

        if ($this->groups) {
            $sql .= ' group by ' . implode(', ', array_map(fn($c) => $this->wrap($c), $this->groups));
        }

        if ($this->havings) {
            $parts = [];

            foreach ($this->havings as $h) {
                $parts[] = ($parts ? $h['boolean'] . ' ' : '') . $this->wrap($h['column']) . ' ' . $h['operator'] . ' ?';
                $bindings[] = $h['value'];
            }

            $sql .= ' having ' . implode(' ', $parts);
        }

        if ($this->orders) {
            $sql .= ' order by ' . implode(', ', array_map(
                fn($o) => $this->wrap($o[0]) . ' ' . $o[1],
                $this->orders
            ));
        }

        $limit = $this->limit ?? ($this->offset !== null ? PHP_INT_MAX : null);

        if ($limit !== null) {
            $sql .= ' limit ' . $limit;
        }

        if ($this->offset !== null) {
            $sql .= ' offset ' . $this->offset;
        }

        return $sql;
    }

    private function joinOperator(string $operator): string
    {
        if (!in_array($operator, ['=', '!=', '<>', '<', '<=', '>', '>='], true)) {
            throw new InvalidArgumentException("Invalid join operator [$operator].");
        }

        return $operator;
    }

    private function whereSql(array &$bindings): string
    {
        $sql = $this->compileWheres($bindings);

        return $sql === '' ? '' : ' where ' . $sql;
    }

    private function compileWheres(array &$bindings): string
    {
        $parts = [];

        foreach ($this->wheres as $w) {
            switch ($w['type']) {
                case 'basic':
                    $sql = $this->wrap($w['column']) . ' ' . $w['operator'] . ' ?';
                    $bindings[] = $w['value'];
                    break;

                case 'null':
                    $sql = $this->wrap($w['column']) . ($w['not'] ? ' is not null' : ' is null');
                    break;

                case 'in':
                    if ($w['values'] === []) {
                        $sql = $w['not'] ? '1 = 1' : '0 = 1';
                        break;
                    }
                    $sql = $this->wrap($w['column']) . ($w['not'] ? ' not in ' : ' in ')
                        . '(' . implode(', ', array_fill(0, count($w['values']), '?')) . ')';
                    array_push($bindings, ...$w['values']);
                    break;

                case 'column':
                    $sql = $this->wrap($w['first']) . ' ' . $w['operator'] . ' ' . $this->wrap($w['second']);
                    break;

                case 'exists':
                    $sql = ($w['not'] ? 'not exists' : 'exists') . ' (' . $w['query']->compileSelect($bindings) . ')';
                    break;

                case 'nested':
                    $inner = $w['query']->compileWheres($bindings);
                    if ($inner === '') {
                        continue 2;
                    }
                    $sql = '(' . $inner . ')';
                    break;
            }

            $parts[] = ($parts ? $w['boolean'] . ' ' : '') . $sql;
        }

        return implode(' ', $parts);
    }

    private function wrap(string $value): string
    {
        if ($value === '*') {
            return '*';
        }

        // agregati: count(*), sum(price) as total... (samo ove funkcije, argument je kolona ili *)
        if (preg_match('/^(count|sum|avg|min|max)\(\s*(\*|[A-Za-z_][A-Za-z0-9_.]*)\s*\)(?:\s+as\s+([A-Za-z_]\w*))?$/i', $value, $m)) {
            $sql = strtolower($m[1]) . '(' . ($m[2] === '*' ? '*' : $this->wrap($m[2])) . ')';

            return ($m[3] ?? '') !== '' ? $sql . ' as ' . $this->wrap($m[3]) : $sql;
        }

        if (preg_match('/^(.+?)\s+as\s+(\w+)$/i', $value, $m)) {
            return $this->wrap($m[1]) . ' as ' . $this->wrap($m[2]);
        }

        $quote = $this->connection->driver() === 'mysql' ? '`' : '"';

        return implode('.', array_map(function (string $part) use ($quote, $value) {
            if ($part === '*') {
                return '*';
            }

            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $part)) {
                throw new InvalidArgumentException("Invalid identifier [$value].");
            }

            return $quote . $part . $quote;
        }, explode('.', $value)));
    }
}
