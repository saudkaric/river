<?php

declare(strict_types=1);

namespace River\Core\Database\Schema;

use InvalidArgumentException;

class Blueprint
{
    /** @var ColumnDefinition[] */
    private array $columns = [];

    public function __construct(private string $table, private string $driver) {}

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

    /** @return string[] */
    public function toSql(): array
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
                [$refTable, $refColumn] = $c->references;
                $fk = 'foreign key (' . $q($c->name) . ') references ' . $q($refTable) . ' (' . $q($refColumn) . ')';

                if ($c->onDelete !== null) {
                    $fk .= ' on delete ' . $c->onDelete;
                }

                $defs[] = $fk;
            }

            if ($c->isIndex) {
                $extra[] = 'create index ' . $q("{$this->table}_{$c->name}_index")
                    . ' on ' . $q($this->table) . ' (' . $q($c->name) . ')';
            }
        }

        return ['create table ' . $q($this->table) . ' (' . implode(', ', $defs) . ')', ...$extra];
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
