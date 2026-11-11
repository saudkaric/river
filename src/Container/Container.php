<?php

declare(strict_types=1);

namespace River\Core\Container;

use Closure;
use ReflectionClass;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use River\Core\Exceptions\HttpException;
use River\Core\Http\FormRequest;
use River\Core\Http\Request;
use River\Core\Routing\RouteBindable;
use RuntimeException;

class Container
{
    private array $bindings = [];
    private array $instances = [];

    public function bind(string $abstract, Closure|string|null $concrete = null, bool $shared = false): void
    {
        $this->bindings[$abstract] = [$concrete ?? $abstract, $shared];
    }

    public function singleton(string $abstract, Closure|string|null $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    public function instance(string $abstract, object $instance): void
    {
        $this->instances[$abstract] = $instance;
    }

    public function make(string $abstract, array $params = []): object
    {
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        [$concrete, $shared] = $this->bindings[$abstract] ?? [$abstract, false];

        $object = match (true) {
            $concrete instanceof Closure => $concrete($this),
            $concrete !== $abstract      => $this->make($concrete, $params),
            default                      => $this->build($concrete, $params),
        };

        if ($shared) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    /** Poziva closure ili [Klasa, 'metoda'] i auto-wire-uje parametre. */
    public function call(Closure|array $callable, array $params = []): mixed
    {
        if (is_array($callable)) {
            [$class, $method] = $callable;
            $object = is_object($class) ? $class : $this->make($class);
            $ref = new ReflectionMethod($object, $method);

            return $ref->invokeArgs($object, $this->resolve($ref->getParameters(), $params));
        }

        $ref = new ReflectionFunction($callable);

        return $ref->invokeArgs($this->resolve($ref->getParameters(), $params));
    }

    private function build(string $class, array $params): object
    {
        if (!class_exists($class) && !interface_exists($class)) {
            throw new RuntimeException("Class $class not found.");
        }

        $ref = new ReflectionClass($class);

        if (!$ref->isInstantiable()) {
            throw new RuntimeException("$class is not instantiable. Bind it in the container first.");
        }

        $constructor = $ref->getConstructor();

        if ($constructor === null) {
            return new $class();
        }

        return $ref->newInstanceArgs($this->resolve($constructor->getParameters(), $params));
    }

    private function resolve(array $parameters, array $given): array
    {
        $args = [];

        foreach ($parameters as $p) {
            $name = $p->getName();
            $type = $p->getType();

            if (array_key_exists($name, $given)) {
                $args[] = $this->bindParameter($given[$name], $type);
            } elseif ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $args[] = $this->makeDependency($type->getName());
            } elseif ($p->isDefaultValueAvailable()) {
                $args[] = $p->getDefaultValue();
            } elseif ($type?->allowsNull()) {
                $args[] = null;
            } else {
                throw new RuntimeException("Cannot resolve parameter \${$name}.");
            }
        }

        return $args;
    }

    /** FormRequest se gradi iz trenutnog requesta, pa se autorizuje i validira prije ulaska u kontroler. */
    private function makeDependency(string $class): object
    {
        if (is_a($class, FormRequest::class, true)) {
            return $class::createFrom($this->make(Request::class))->resolveAndValidate();
        }

        return $this->make($class);
    }

    /** Za parametar tipa Model (RouteBindable) učitava model iz vrijednosti u URL-u. */
    private function bindParameter(mixed $value, ?ReflectionType $type): mixed
    {
        if (
            $type instanceof ReflectionNamedType
            && !$type->isBuiltin()
            && is_a($type->getName(), RouteBindable::class, true)
            && (is_string($value) || is_int($value))
        ) {
            $class = $type->getName();

            return $class::resolveRouteBinding($value)
                ?? throw new HttpException(404, basename(str_replace('\\', '/', $class)) . ' not found');
        }

        return $this->cast($value, $type);
    }

    private function cast(mixed $value, ?ReflectionType $type): mixed
    {
        if (!$type instanceof ReflectionNamedType || !is_string($value)) {
            return $value;
        }

        return match ($type->getName()) {
            'int'   => (int) $value,
            'float' => (float) $value,
            'bool'  => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => $value,
        };
    }

    public function has(string $abstract): bool
    {
        return isset($this->instances[$abstract]) || isset($this->bindings[$abstract]);
    }
}
