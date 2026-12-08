<?php

declare(strict_types=1);

namespace River\Core\Queue;

use Closure;
use LogicException;
use River\Core\Database\Model;
use ReflectionClass;
use ReflectionProperty;

/**
 * Modeli u svojstvima (i u nizovima) se serijalizuju kao [klasa, id] i pri izvršavanju
 * ponovo učitavaju iz baze, pa job uvijek radi sa svježim podacima. Obrisan model => ModelNotFoundException.
 *
 * Koristi ga Job, a može i bilo koja klasa događaja koja ide u red (npr. UserRegistered).
 */
trait SerializesModels
{
    public function __serialize(): array
    {
        $data = [];

        foreach ($this->serializableQueueProperties() as [$class, $name]) {
            $property = new ReflectionProperty($class, $name);

            if (!$property->isInitialized($this)) {
                continue;
            }

            $data[$class . '::' . $name] = $this->packQueueValue($property->getValue($this));
        }

        return $data;
    }

    public function __unserialize(array $data): void
    {
        foreach ($data as $key => $value) {
            [$class, $name] = explode('::', (string) $key, 2);

            $assign = Closure::bind(function (string $name, mixed $value): void {
                $this->$name = $value;
            }, $this, $class);

            $assign($name, $this->unpackQueueValue($value));
        }
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function serializableQueueProperties(): array
    {
        $found = [];

        for ($ref = new ReflectionClass($this); $ref !== false; $ref = $ref->getParentClass()) {
            foreach ($ref->getProperties() as $property) {
                if ($property->isStatic() || $property->getDeclaringClass()->getName() !== $ref->getName()) {
                    continue;
                }

                $found[] = [$ref->getName(), $property->getName()];
            }
        }

        return $found;
    }

    private function packQueueValue(mixed $value): mixed
    {
        if ($value instanceof Model) {
            $id = $value->getRawAttribute($value->primaryKey());

            if ($id === null) {
                throw new LogicException('Cannot queue an unsaved ' . $value::class . ' model.');
            }

            return new ModelIdentifier($value::class, $id);
        }

        if (is_array($value)) {
            return array_map(fn($item) => $this->packQueueValue($item), $value);
        }

        return $value;
    }

    private function unpackQueueValue(mixed $value): mixed
    {
        if ($value instanceof ModelIdentifier) {
            return ($value->class)::find($value->id)
                ?? throw new ModelNotFoundException("Model [{$value->class}] #{$value->id} no longer exists.");
        }

        if (is_array($value)) {
            return array_map(fn($item) => $this->unpackQueueValue($item), $value);
        }

        return $value;
    }
}
