<?php

declare(strict_types=1);

namespace River\Core\Database;

use RuntimeException;

/** use HasFactory; => User::factory(). Factory se traži kao Database\Factories\<Model>Factory. */
trait HasFactory
{
    public static function factory(): Factory
    {
        $factory = static::newFactory();

        if ($factory === null) {
            $class = 'Database\\Factories\\' . basename(str_replace('\\', '/', static::class)) . 'Factory';

            if (!class_exists($class)) {
                throw new RuntimeException("Factory [$class] not found. Create it with: php craft make:factory " . basename(str_replace('\\', '/', static::class)) . 'Factory');
            }

            $factory = new $class();
        }

        return $factory;
    }

    /** Preklopi u modelu ako factory ima drugo ime ili mjesto. */
    protected static function newFactory(): ?Factory
    {
        return null;
    }
}
