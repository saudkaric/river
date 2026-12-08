<?php

declare(strict_types=1);

namespace River\Core\Database\Schema;

use InvalidArgumentException;
use RuntimeException;

class Blueprint
{
    /** @var ColumnDefinition[] */
    private array $columns = [];

    /** @var array<int, array{unique: bool, columns: string[], name: ?string}> */
    private array $indexes = [];

    /** @var array<int, array{0: string, 1: mixed}> naredbe za Schema::table(), redom kako su pozvane */
    private array $commands = [];

    public function __construct(
        private string $table,
        private string $driver,
        private bool $alter = false,
    ) {}

    public static function quote(string $name, string $driver): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
            throw new InvalidArgumentException("Invalid identifier [$name].");
        }

        $q = $driver === 'mysql' ? '`' : '"';

        return $q . $name . $q;
    }

    private function add(string $type, string $name, array $params = []): ColumnDefinition
    {
        return $this->columns[] = new ColumnDefinition($type, $name, $params);
    }

    public function id(string $name = 'id'): ColumnDefinition                  { return $this->add('id', $name); }
    public function string(string $name, int $length = 255): ColumnDefinition  { return $this->add('string', $name, ['length' => $length]); }
    public function text(string $name): ColumnDefinition                       { return $this->add('text', $name); }
    public function longText(string $name): ColumnDefinition                   { return $this->add('longText', $name); }
    public function integer(string $name): ColumnDefinition                    { return $this->add('integer', $name); }
    public function bigInteger(string $name): ColumnDefinition                 { return $this->add('bigInteger', $name); }
    public function boolean(string $name): ColumnDefinition                    { return $this->add('boolean', $name); }
    public function date(string $name): ColumnDefinition                       { return $this->add('date', $name); }
    public function timestamp(string $name): ColumnDefinition                  { return $this->add('timestamp', $name); }
    public function json(string $name): ColumnDefinition                       { return $this->add('json', $name); }
    public function foreignId(string $name): ColumnDefinition                  { return $this->add('foreignId', $name); }

    public function decimal(string $name, int $precision = 8, int $scale = 2): ColumnDefinition
    {
        return $this->add('decimal', $name, ['precision' => $precision, 'scale' => $scale]);
    }

    public function timestamps(): void
    {
        $this->timestamp('created_at')->nullable();
        $this->timestamp('updated_at')->nullable();
    }

    /** nullable timestamp deleted_at, za modele sa SoftDeletes */
    public function softDeletes(string $column = 'deleted_at'): ColumnDefinition
    {
        return $this->timestamp($column)->nullable();
    }

    public function dropSoftDeletes(string $column = 'deleted_at'): static
    {
        return $this->dropColumn($column);
    }

    // ---------- indeksi (rade i u create i u table) ----------

    /** index('email'), index(['a', 'b']), index('email', 'moj_indeks') */
    public function index(string|array $columns, ?string $name = null): static
    {
        $this->indexes[] = ['unique' => false, 'columns' => (array) $columns, 'name' => $name];

        return $this;
    }

    public function unique(string|array $columns, ?string $name = null): static
    {
        $this->indexes[] = ['unique' => true, 'columns' => (array) $columns, 'name' => $name];

        return $this;
    }

    // ---------- izmjene (samo Schema::table) ----------

    /** dropColumn('legacy') ili dropColumn(['a', 'b']) */
    public function dropColumn(string|array $columns): static
    {
        foreach ((array) $columns as $column) {
            $this->commands[] = ['dropColumn', $column];
        }

        return $this;
    }

    public function renameColumn(string $from, string $to): static
    {
        $this->commands[] = ['renameColumn', [$from, $to]];

        return $this;
    }

    /**
     * dropIndex('naziv_indeksa')   => tačan naziv
     * dropIndex(['a', 'b'])        => indeks koji je napravio index(['a', 'b']) (naziv tabela_a_b_index)
     */
    public function dropIndex(string|array $nameOrColumns): static
    {
        $this->commands[] = ['dropIndex', $this->resolveIndexName($nameOrColumns, 'index')];

        return $this;
    }

    /**
     * dropUnique('naziv')   => tačan naziv (npr. kolona koja je u create tabeli imala ->unique(), na MySQL se zove kao kolona)
     * dropUnique('email')   nije isto što i dropUnique(['email']) => ovo drugo traži tabela_email_unique
     */
    public function dropUnique(string|array $nameOrColumns): static
    {
        $this->commands[] = ['dropIndex', $this->resolveIndexName($nameOrColumns, 'unique')];

        return $this;
    }

    private function resolveIndexName(string|array $nameOrColumns, string $type): string
    {
        return is_string($nameOrColumns) ? $nameOrColumns : $this->indexName($nameOrColumns, $type);
    }

    private function indexName(array $columns, string $type): string
    {
        return $this->table . '_' . implode('_', $columns) . '_' . $type;
    }

    // ---------- SQL ----------

    /** @return string[] */
    public function toSql(): array
    {
        return $this->alter ? $this->alterSql() : $this->createSql();
    }

    private function createSql(): array
    {
        $q = fn(string $name) => self::quote($name, $this->driver);
        $defs = [];
        $extra = [];

        foreach ($this->columns as $c) {
            $defs[] = $this->columnSql($c);
        }

        foreach ($this->columns as $c) {
            if ($c->isUnique) {
                $defs[] = 'unique (' . $q($c->name) . ')';
            }

            if ($c->references !== null) {
                $defs[] = $this->foreignKeySql($c);
            }

            if ($c->isIndex) {
                $extra[] = 'create index ' . $q("{$this->table}_{$c->name}_index")
                    . ' on ' . $q($this->table) . ' (' . $q($c->name) . ')';
            }
        }

        return [
            'create table ' . $q($this->table) . ' (' . implode(', ', $defs) . ')',
            ...$extra,
            ...$this->explicitIndexSql(),
        ];
    }

    private function alterSql(): array
    {
        $mysql = $this->driver === 'mysql';
        $q = fn(string $name) => self::quote($name, $this->driver);
        $table = $q($this->table);
        $sql = [];

        foreach ($this->columns as $c) {
            if ($c->isChange) {
                if (!$mysql) {
                    throw new RuntimeException('change() is only supported on MySQL.');
                }

                $sql[] = "alter table $table modify column " . $this->columnSql($c);

                continue;
            }

            $statement = "alter table $table add column " . $this->columnSql($c);

            if ($mysql && $c->after !== null) {
                $statement .= ' after ' . $q($c->after);
            }

            $sql[] = $statement;
        }

        foreach ($this->columns as $c) {
            if ($c->isChange) {
                continue;
            }

            if ($c->isUnique) {
                $sql[] = 'create unique index ' . $q($this->indexName([$c->name], 'unique'))
                    . " on $table (" . $q($c->name) . ')';
            }

            if ($c->isIndex) {
                $sql[] = 'create index ' . $q($this->indexName([$c->name], 'index'))
                    . " on $table (" . $q($c->name) . ')';
            }

            // SQLite ne podržava dodavanje foreign key-a nakon create table
            if ($c->references !== null && $mysql) {
                $sql[] = "alter table $table add " . $this->foreignKeySql($c);
            }
        }

        foreach ($this->commands as [$command, $arg]) {
            $sql[] = match ($command) {
                'dropColumn'   => "alter table $table drop column " . $q($arg),
                'renameColumn' => "alter table $table rename column " . $q($arg[0]) . ' to ' . $q($arg[1]),
                'dropIndex'    => $mysql
                    ? "alter table $table drop index " . $q($arg)
                    : 'drop index ' . $q($arg),
            };
        }

        return [...$sql, ...$this->explicitIndexSql()];
    }

    /** @return string[] */
    private function explicitIndexSql(): array
    {
        $q = fn(string $name) => self::quote($name, $this->driver);
        $sql = [];

        foreach ($this->indexes as $index) {
            $name = $index['name'] ?? $this->indexName($index['columns'], $index['unique'] ? 'unique' : 'index');

            $sql[] = 'create ' . ($index['unique'] ? 'unique ' : '') . 'index ' . $q($name)
                . ' on ' . $q($this->table)
                . ' (' . implode(', ', array_map($q, $index['columns'])) . ')';
        }

        return $sql;
    }

    private function foreignKeySql(ColumnDefinition $c): string
    {
        $q = fn(string $name) => self::quote($name, $this->driver);

        [$refTable, $refColumn] = $c->references;
        $fk = 'foreign key (' . $q($c->name) . ') references ' . $q($refTable) . ' (' . $q($refColumn) . ')';

        if ($c->onDelete !== null) {
            $fk .= ' on delete ' . $c->onDelete;
        }

        return $fk;
    }

    private function columnSql(ColumnDefinition $c): string
    {
        $mysql = $this->driver === 'mysql';
        $name = self::quote($c->name, $this->driver);

        if ($c->type === 'id') {
            return $name . ' ' . ($mysql
                ? 'bigint unsigned not null auto_increment primary key'
                : 'integer primary key autoincrement');
        }

        $type = match ($c->type) {
            'string'     => 'varchar(' . $c->params['length'] . ')',
            'text'       => 'text',
            'longText'   => $mysql ? 'longtext' : 'text',
            'integer'    => $mysql ? 'int' : 'integer',
            'bigInteger' => $mysql ? 'bigint' : 'integer',
            'boolean'    => $mysql ? 'tinyint(1)' : 'integer',
            'decimal'    => $mysql ? "decimal({$c->params['precision']}, {$c->params['scale']})" : 'numeric',
            'date'       => 'date',
            'timestamp'  => $mysql ? 'timestamp' : 'datetime',
            'json'       => $mysql ? 'json' : 'text',
            'foreignId'  => $mysql ? 'bigint unsigned' : 'integer',
        };

        $sql = $name . ' ' . $type;

        if (!$c->isNullable) {
            $sql .= ' not null';
        } elseif ($mysql) {
            $sql .= ' null';
        }

        if ($c->usesCurrent) {
            $sql .= ' default current_timestamp';
        } elseif ($c->hasDefault) {
            $sql .= ' default ' . $this->literal($c->defaultValue);
        }

        return $sql;
    }

    private function literal(mixed $value): string
    {
        return match (true) {
            $value === null          => 'null',
            is_bool($value)          => $value ? '1' : '0',
            is_int($value), is_float($value) => (string) $value,
            default                  => "'" . str_replace("'", "''", (string) $value) . "'",
        };
    }
}
