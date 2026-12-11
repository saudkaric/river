<?php

declare(strict_types=1);

namespace River\Core\Database;

use Closure;
use LogicException;
use River\Core\Support\Faker;

/**
 * Pravi modele sa lažnim podacima, za testove i seedere.
 *
 *   User::factory()->create();                              // jedan u bazi
 *   User::factory()->count(3)->create(['active' => true]);  // niz od tri
 *   Note::factory()->make();                                // samo objekt, bez baze
 *   Note::factory()->for($user)->create();                  // user_id iz $user (ili ->state(['user_id' => $user->id]))
 *   Task::factory()->state(['priority' => 'high'])->create();
 *   Task::factory()->sequence(['priority' => 'low'], ['priority' => 'high'])->count(4)->create();
 *
 * Vrijednost u definition() može biti Closure (prima ostale atribute), Model, ili druga Factory
 * (kreira se i uzima njen id; kod make()/raw() je null da se baza ne dira).
 */
abstract class Factory
{
    /** @var class-string<Model>|null  zadano: App\Models\<Ime> za <Ime>Factory */
    protected ?string $model = null;

    private int $count = 1;
    /** @var array<int, array|Closure> */
    private array $states = [];
    private array $sequence = [];
    private int $sequenceIndex = 0;
    /** @var Closure[] */
    private array $afterMaking = [];
    /** @var Closure[] */
    private array $afterCreating = [];
    private ?Faker $faker = null;

    abstract public function definition(): array;

    public static function new(): static
    {
        return new static();
    }

    /** @return class-string<Model> */
    public function modelClass(): string
    {
        return $this->model ?? 'App\\Models\\' . preg_replace('/Factory$/', '', basename(str_replace('\\', '/', static::class)));
    }

    protected function fake(): Faker
    {
        return $this->faker ??= new Faker();
    }

    public function count(int $count): static
    {
        $clone = clone $this;
        $clone->count = max(1, $count);

        return $clone;
    }

    /** Dodaje stanje: niz atributa ili closure(array $atributi): array. Kasnije stanje pobjeđuje ranije. */
    public function state(array|Closure $state): static
    {
        $clone = clone $this;
        $clone->states[] = $state;

        return $clone;
    }

    /** Svaki sljedeći model dobija sljedeće stanje, ciklično. */
    public function sequence(array ...$states): static
    {
        $clone = clone $this;
        $clone->sequence = $states;
        $clone->sequenceIndex = 0;

        return $clone;
    }

    /** Veže na roditelja: ->for($user) postavlja user_id; ->for($note, 'note_id') eksplicitno. */
    public function for(Model $parent, ?string $foreignKey = null): static
    {
        $foreignKey ??= Model::snakeNameOf($parent::class) . '_id';

        return $this->state([$foreignKey => $parent->getKey()]);
    }

    public function afterMaking(Closure $callback): static
    {
        $clone = clone $this;
        $clone->afterMaking[] = $callback;

        return $clone;
    }

    public function afterCreating(Closure $callback): static
    {
        $clone = clone $this;
        $clone->afterCreating[] = $callback;

        return $clone;
    }

    /** Atributi bez modela (ugniježđene factory vrijednosti postaju null). */
    public function raw(array $overrides = []): array
    {
        return $this->resolve($overrides, false);
    }

    /** @return Model|Model[]  jedan model, a uz count(n>1) niz */
    public function make(array $overrides = []): Model|array
    {
        return $this->build($overrides, false);
    }

    /** @return Model|Model[] */
    public function create(array $overrides = []): Model|array
    {
        return $this->build($overrides, true);
    }

    private function build(array $overrides, bool $persist): Model|array
    {
        $models = [];
        $class = $this->modelClass();

        if (!is_subclass_of($class, Model::class)) {
            throw new LogicException("Factory model [$class] is not a Model.");
        }

        for ($i = 0; $i < $this->count; $i++) {
            $model = new $class();
            $model->forceFill($this->resolve($overrides, $persist, $i));

            foreach ($this->afterMaking as $callback) {
                $callback($model);
            }

            if ($persist) {
                $model->save();

                foreach ($this->afterCreating as $callback) {
                    $callback($model);
                }
            }

            $models[] = $model;
        }

        return $this->count === 1 ? $models[0] : $models;
    }

    private function resolve(array $overrides, bool $persist, int $index = 0): array
    {
        $attributes = $this->definition();

        foreach ($this->states as $state) {
            $attributes = array_merge($attributes, $state instanceof Closure ? $state($attributes) : $state);
        }

        if ($this->sequence !== []) {
            $attributes = array_merge($attributes, $this->sequence[$index % count($this->sequence)]);
        }

        $attributes = array_merge($attributes, $overrides);

        foreach ($attributes as $key => $value) {
            if ($value instanceof Closure) {
                $value = $value($attributes);
            }

            $attributes[$key] = match (true) {
                $value instanceof Factory => $persist ? $value->create()->getKey() : null,
                $value instanceof Model   => $value->getKey(),
                default                   => $value,
            };
        }

        return $attributes;
    }
}
