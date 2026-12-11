<?php

declare(strict_types=1);

namespace River\Core\Database;

use JsonSerializable;
use ReflectionMethod;
use ReflectionNamedType;
use River\Core\Database\Relations\BelongsTo;
use River\Core\Database\Relations\BelongsToMany;
use River\Core\Database\Relations\HasMany;
use River\Core\Database\Relations\HasOne;
use River\Core\Database\Relations\Relation;
use River\Core\Events\Dispatcher;
use River\Core\Exceptions\HttpException;
use River\Core\Routing\RouteBindable;

/**
 * @method static ModelQuery where(string|\Closure $column, mixed $operator = null, mixed $value = null)
 * @method static ModelQuery whereIn(string $column, array $values)
 * @method static ModelQuery orderBy(string $column, string $direction = 'asc')
 * @method static ModelQuery latest(string $column = 'id')
 * @method static ModelQuery limit(int $limit)
 * @method static ?static first()
 * @method static int count(string $column = '*')
 */
abstract class Model implements JsonSerializable, RouteBindable
{
    protected ?string $table = null;
    protected string $primaryKey = 'id';
    protected array $fillable = [];
    protected array $hidden = [];
    protected array $casts = [];
    protected bool $timestamps = true;

    protected array $attributes = [];
    protected array $original = [];
    protected array $relations = [];
    protected bool $exists = false;

    /** Šta je promijenjeno pri posljednjem save() (vidljivo u updated/created listenerima). */
    protected array $changes = [];

    private const MODEL_EVENTS = ['saving', 'saved', 'creating', 'created', 'updating', 'updated', 'deleting', 'deleted'];

    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    // ---------- naming ----------

    protected static function snakeName(string $class): string
    {
        $base = basename(str_replace('\\', '/', $class));

        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $base));
    }

    /** user => "user", BlogPost => "blog_post" (za ime vanjskog ključa). */
    public static function snakeNameOf(string $class): string
    {
        return static::snakeName($class);
    }

    public static function tableFor(string $class): string
    {
        $snake = static::snakeName($class);

        return match (true) {
            (bool) preg_match('/[^aeiou]y$/', $snake)     => substr($snake, 0, -1) . 'ies',
            (bool) preg_match('/(s|x|z|ch|sh)$/', $snake) => $snake . 'es',
            default                                        => $snake . 's',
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

    public static function with(string|array ...$relations): ModelQuery
    {
        return static::query()->with(...$relations);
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

    // ---------- route binding ----------

    public function getKey(): int|string|null
    {
        return $this->attributes[$this->primaryKey] ?? null;
    }

    public function getRouteKey(): int|string
    {
        return $this->attributes[$this->primaryKey];
    }

    /** Za slug umjesto id-ja, redefiniši ovu metodu u modelu. */
    public static function resolveRouteBinding(int|string $value): ?static
    {
        return static::find($value);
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

    /** Postavlja atribute mimo $fillable (za factories i internu upotrebu, nikad za korisnički unos). */
    public function forceFill(array $attributes): static
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute((string) $key, $value);
        }

        return $this;
    }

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
        if (!$this->fireModelEvent('saving')) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        if ($this->exists) {
            if ($this->getDirty() !== []) {
                if (!$this->fireModelEvent('updating')) {
                    return false;
                }

                $dirty = $this->getDirty();   // listeneri su mogli promijeniti atribute

                if ($dirty !== []) {
                    if ($this->timestamps) {
                        $dirty['updated_at'] = $this->attributes['updated_at'] = $now;
                    }

                    DB::table($this->table())
                        ->where($this->primaryKey, $this->attributes[$this->primaryKey])
                        ->update($dirty);

                    $this->changes = $dirty;
                    $this->original = $this->attributes;

                    $this->fireModelEvent('updated');
                }
            }
        } else {
            if (!$this->fireModelEvent('creating')) {
                return false;
            }

            if ($this->timestamps) {
                $this->attributes['created_at'] ??= $now;
                $this->attributes['updated_at'] ??= $now;
            }

            $id = DB::table($this->table())->insertGetId($this->attributes);

            $this->attributes[$this->primaryKey] ??= $id;
            $this->exists = true;
            $this->changes = $this->attributes;
            $this->original = $this->attributes;

            $this->fireModelEvent('created');
        }

        $this->fireModelEvent('saved');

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

        if (!$this->fireModelEvent('deleting')) {
            return false;
        }

        DB::table($this->table())->where($this->primaryKey, $this->attributes[$this->primaryKey])->delete();
        $this->exists = false;

        $this->fireModelEvent('deleted');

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

    /** isDirty() = ima li ikakvih izmjena; isDirty('title') ili isDirty(['title', 'body']) = bar jedno od tih polja. */
    public function isDirty(string|array|null $keys = null): bool
    {
        $dirty = $this->getDirty();

        if ($keys === null) {
            return $dirty !== [];
        }

        foreach ((array) $keys as $key) {
            if (array_key_exists($key, $dirty)) {
                return true;
            }
        }

        return false;
    }

    public function isClean(string|array|null $keys = null): bool
    {
        return !$this->isDirty($keys);
    }

    // ---------- events ----------

    public static function modelEventName(string $event): string
    {
        return 'model.' . $event . ':' . static::class;
    }

    /** false iz listenera (saving, creating, updating, deleting...) otkazuje operaciju. */
    protected function fireModelEvent(string $event): bool
    {
        $responses = app(Dispatcher::class)->dispatch(static::modelEventName($event), [$this]);

        return !in_array(false, $responses, true);
    }

    public static function registerModelEvent(string $event, mixed $listener): void
    {
        app(Dispatcher::class)->listen(static::modelEventName($event), $listener);
    }

    public static function saving(mixed $listener): void   { static::registerModelEvent('saving', $listener); }
    public static function saved(mixed $listener): void    { static::registerModelEvent('saved', $listener); }
    public static function creating(mixed $listener): void { static::registerModelEvent('creating', $listener); }
    public static function created(mixed $listener): void  { static::registerModelEvent('created', $listener); }
    public static function updating(mixed $listener): void { static::registerModelEvent('updating', $listener); }
    public static function updated(mixed $listener): void  { static::registerModelEvent('updated', $listener); }
    public static function deleting(mixed $listener): void { static::registerModelEvent('deleting', $listener); }
    public static function deleted(mixed $listener): void  { static::registerModelEvent('deleted', $listener); }

    /** Observer: objekat ili klasa čije se metode zovu kao eventi (creating, updated, restored...). */
    public static function observe(string|object $observer): void
    {
        $observer = is_string($observer) ? app()->make($observer) : $observer;

        $events = self::MODEL_EVENTS;

        if (method_exists(static::class, 'getDeletedAtColumn')) {
            array_push($events, 'restoring', 'restored');
        }

        foreach ($events as $event) {
            if (method_exists($observer, $event)) {
                static::registerModelEvent($event, [$observer, $event]);
            }
        }
    }

    public function getChanges(): array
    {
        return $this->changes;
    }

    public function wasChanged(?string $key = null): bool
    {
        return $key === null ? $this->changes !== [] : array_key_exists($key, $this->changes);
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

    /** Sirova vrijednost iz baze, bez accessora i castova. */
    public function getRawAttribute(string $key): mixed
    {
        return $this->attributes[$key] ?? null;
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

    // ---------- relations ----------

    protected function hasMany(string $related, ?string $foreignKey = null, ?string $localKey = null): HasMany
    {
        return new HasMany($this, $related, $foreignKey ?? static::snakeName(static::class) . '_id', $localKey ?? $this->primaryKey);
    }

    protected function hasOne(string $related, ?string $foreignKey = null, ?string $localKey = null): HasOne
    {
        return new HasOne($this, $related, $foreignKey ?? static::snakeName(static::class) . '_id', $localKey ?? $this->primaryKey);
    }

    protected function belongsTo(string $related, ?string $foreignKey = null, ?string $ownerKey = null): BelongsTo
    {
        return new BelongsTo(
            $this,
            $related,
            $foreignKey ?? static::snakeName($related) . '_id',
            $ownerKey ?? (new $related())->primaryKey(),
        );
    }

    protected function belongsToMany(
        string $related,
        ?string $pivotTable = null,
        ?string $foreignPivotKey = null,
        ?string $relatedPivotKey = null,
    ): BelongsToMany {
        $names = [static::snakeName(static::class), static::snakeName($related)];
        sort($names);

        return new BelongsToMany(
            $this,
            $related,
            $pivotTable ?? implode('_', $names),
            $foreignPivotKey ?? static::snakeName(static::class) . '_id',
            $relatedPivotKey ?? static::snakeName($related) . '_id',
            $this->primaryKey,
            (new $related())->primaryKey(),
        );
    }

    /** Samo javne metode sa povratnim tipom Relation su relacije (zaštita od $model->delete). */
    public function isRelationMethod(string $name): bool
    {
        if (!method_exists($this, $name)) {
            return false;
        }

        $method = new ReflectionMethod($this, $name);

        if (!$method->isPublic() || $method->isStatic()) {
            return false;
        }

        $type = $method->getReturnType();

        return $type instanceof ReflectionNamedType && is_a($type->getName(), Relation::class, true);
    }

    public function setRelation(string $name, mixed $value): static
    {
        $this->relations[$name] = $value;

        return $this;
    }

    public function relationLoaded(string $name): bool
    {
        return array_key_exists($name, $this->relations);
    }

    /** Eager load na već učitanom modelu: $user->load('posts', 'roles', 'posts.comments'). */
    public function load(string ...$names): static
    {
        ModelQuery::loadInto([$this], $names);

        return $this;
    }

    /** Rezultat withCount(): upisuje se kao "<relacija>_count" i ne računa se kao izmjena modela. */
    public function setCount(string $relation, int $count): static
    {
        $key = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $relation)) . '_count';

        $this->attributes[$key] = $this->original[$key] = $count;

        return $this;
    }

    // ---------- magic ----------

    public function __get(string $key): mixed
    {
        if (array_key_exists($key, $this->relations)) {
            return $this->relations[$key];
        }

        if (!array_key_exists($key, $this->attributes) && $this->isRelationMethod($key)) {
            return $this->relations[$key] = $this->$key()->getResults();
        }

        return $this->getAttribute($key);
    }

    public function __set(string $key, mixed $value): void
    {
        $this->setAttribute($key, $value);
    }

    public function __isset(string $key): bool
    {
        return isset($this->attributes[$key]) || isset($this->relations[$key]);
    }

    public function toArray(): array
    {
        $out = [];

        foreach (array_keys($this->attributes) as $key) {
            if (!in_array($key, $this->hidden, true)) {
                $out[$key] = $this->getAttribute($key);
            }
        }

        foreach ($this->relations as $name => $value) {
            if (in_array($name, $this->hidden, true)) {
                continue;
            }

            $out[$name] = match (true) {
                $value instanceof self => $value->toArray(),
                is_array($value)       => array_map(fn($item) => $item instanceof self ? $item->toArray() : $item, $value),
                default                => $value,
            };
        }

        return $out;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
