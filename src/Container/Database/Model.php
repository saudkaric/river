<?php

declare(strict_types=1);

namespace River\Core\Database;

use JsonSerializable;
use River\Core\Exceptions\HttpException;

/**
 * @method static ModelQuery where(string|\Closure $column, mixed $operator = null, mixed $value = null)
 * @method static ModelQuery whereIn(string $column, array $values)
 * @method static ModelQuery orderBy(string $column, string $direction = 'asc')
 * @method static ModelQuery latest(string $column = 'id')
 * @method static ModelQuery limit(int $limit)
 * @method static int count(string $column = '*')
 */
abstract class Model implements JsonSerializable
{
    protected ?string $table = null;
    protected string $primaryKey = 'id';
    protected array $fillable = [];
    protected array $hidden = [];
    protected array $casts = [];
    protected bool $timestamps = true;

    protected array $attributes = [];
    protected array $original = [];
    protected bool $exists = false;

    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    // ---------- naming ----------

    public static function tableFor(string $class): string
    {
        $base = basename(str_replace('\\', '/', $class));
        $snake = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $base));

        return match (true) {
            (bool) preg_match('/[^aeiou]y$/', $snake)   => substr($snake, 0, -1) . 'ies',
            (bool) preg_match('/(s|x|z|ch|sh)$/', $snake) => $snake . 'es',
            default                                      => $snake . 's',
        };
    }

    public function table(): string
    {
        return $this->table ?? static::tableFor(static::class);
    }

    public function primaryKey(): string
    {
        return $this->primaryKey;
    }

    // ---------- statics ----------

    public static function query(): ModelQuery
    {
        return new ModelQuery(new static());
    }

    public static function all(): array
    {
        return static::query()->get();
    }

    public static function find(int|string $id): ?static
    {
        return static::query()->find($id);
    }

    public static function findOrFail(int|string $id): static
    {
        return static::find($id)
            ?? throw new HttpException(404, basename(str_replace('\\', '/', static::class)) . ' not found');
    }

    public static function create(array $attributes): static
    {
        $model = new static($attributes);
        $model->save();

        return $model;
    }

    public static function __callStatic(string $name, array $args): mixed
    {
        return static::query()->$name(...$args);
    }

    // ---------- hydration ----------

    public function newFromRow(array $row): static
    {
        $model = new static();
        $model->attributes = $row;
        $model->original = $row;
        $model->exists = true;

        return $model;
    }

    // ---------- persistence ----------

    public function fill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            if (in_array($key, $this->fillable, true)) {
                $this->setAttribute($key, $value);
            }
        }

        return $this;
    }

    public function save(): bool
    {
        $now = date('Y-m-d H:i:s');

        if ($this->exists) {
            $dirty = $this->getDirty();

            if ($dirty === []) {
                return true;
            }

            if ($this->timestamps) {
                $dirty['updated_at'] = $this->attributes['updated_at'] = $now;
            }

            DB::table($this->table())
                ->where($this->primaryKey, $this->attributes[$this->primaryKey])
                ->update($dirty);
        } else {
            if ($this->timestamps) {
                $this->attributes['created_at'] ??= $now;
                $this->attributes['updated_at'] ??= $now;
            }

            $id = DB::table($this->table())->insertGetId($this->attributes);

            $this->attributes[$this->primaryKey] ??= $id;
            $this->exists = true;
        }

        $this->original = $this->attributes;

        return true;
    }

    public function update(array $attributes): bool
    {
        return $this->fill($attributes)->save();
    }

    public function delete(): bool
    {
        if (!$this->exists) {
            return false;
        }

        DB::table($this->table())->where($this->primaryKey, $this->attributes[$this->primaryKey])->delete();
        $this->exists = false;

        return true;
    }

    public function getDirty(): array
    {
        $dirty = [];

        foreach ($this->attributes as $key => $value) {
            if (!array_key_exists($key, $this->original) || $this->original[$key] !== $value) {
                $dirty[$key] = $value;
            }
        }

        return $dirty;
    }

    // ---------- attributes ----------

    public function getAttribute(string $key): mixed
    {
        $value = $this->attributes[$key] ?? null;
        $accessor = 'get' . str_replace('_', '', ucwords($key, '_')) . 'Attribute';

        if (method_exists($this, $accessor)) {
            return $this->$accessor($value);
        }

        return $this->cast($key, $value);
    }

    public function setAttribute(string $key, mixed $value): void
    {
        if (($this->casts[$key] ?? null) === 'array' && is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        $this->attributes[$key] = $value;
    }

    private function cast(string $key, mixed $value): mixed
    {
        if ($value === null || !isset($this->casts[$key])) {
            return $value;
        }

        return match ($this->casts[$key]) {
            'int'    => (int) $value,
            'float'  => (float) $value,
            'bool'   => (bool) $value,
            'string' => (string) $value,
            'array'  => is_string($value) ? json_decode($value, true) : $value,
            default  => $value,
        };
    }

    public function __get(string $key): mixed         { return $this->getAttribute($key); }
    public function __set(string $key, mixed $value): void { $this->setAttribute($key, $value); }
    public function __isset(string $key): bool        { return isset($this->attributes[$key]); }

    public function toArray(): array
    {
        $out = [];

        foreach (array_keys($this->attributes) as $key) {
            if (!in_array($key, $this->hidden, true)) {
                $out[$key] = $this->getAttribute($key);
            }
        }

        return $out;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
