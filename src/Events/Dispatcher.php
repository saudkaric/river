<?php

declare(strict_types=1);

namespace River\Core\Events;

use Closure;
use River\Core\Container\Container;
use River\Core\Queue\CallQueuedListener;
use River\Core\Queue\QueueManager;
use River\Core\Queue\ShouldQueue;

class Dispatcher
{
    /** @var array<string, array<int, mixed>> */
    private array $listeners = [];

    /** @var array<string, array<int, mixed>> događaji sa * (npr. 'model.*') */
    private array $wildcards = [];

    public function __construct(private Container $container) {}

    /**
     * listen(UserRegistered::class, SendWelcomeEmail::class)      // klasa => handle()
     * listen(UserRegistered::class, [Audit::class, 'registered'])  // klasa + metoda
     * listen('user.deleted', fn($id) => ...)                       // string događaj + closure
     * listen('model.*', fn(string $event, array $payload) => ...) // wildcard dobija ime i payload
     */
    public function listen(string|array $events, mixed $listener): void
    {
        foreach ((array) $events as $event) {
            if (str_contains($event, '*')) {
                $this->wildcards[$event][] = $listener;
            } else {
                $this->listeners[$event][] = $listener;
            }
        }
    }

    public function hasListeners(string $event): bool
    {
        return $this->getListeners($event) !== [];
    }

    public function forget(string $event): void
    {
        unset($this->listeners[$event], $this->wildcards[$event]);
    }

    /**
     * Objekat kao događaj: dispatch(new UserRegistered($user)) => listener dobija taj objekat.
     * String kao događaj:  dispatch('user.deleted', [$id])      => listener dobija ...$payload.
     *
     * Listener koji vrati false prekida lanac. Vraća odgovore listenera (bez null vrijednosti).
     *
     * @return array<int, mixed>
     */
    public function dispatch(string|object $event, array $payload = []): array
    {
        if (is_object($event)) {
            $name = $event::class;
            $payload = [$event];
        } else {
            $name = $event;
        }

        $responses = [];

        foreach ($this->getListeners($name) as $listener) {
            $response = $listener($name, $payload);

            if ($response === false) {
                $responses[] = false;

                break;
            }

            if ($response !== null) {
                $responses[] = $response;
            }
        }

        return $responses;
    }

    /** @return array<int, Closure> */
    private function getListeners(string $event): array
    {
        $found = [];

        foreach ($this->listeners[$event] ?? [] as $listener) {
            $found[] = $this->wrap($listener, false);
        }

        // listeneri roditeljske klase ili interfejsa važe i za potklase
        if (preg_match('/^[A-Za-z_\\\\][A-Za-z0-9_\\\\]*$/', $event) && class_exists($event)) {
            foreach ([...class_parents($event), ...class_implements($event)] as $parent) {
                foreach ($this->listeners[$parent] ?? [] as $listener) {
                    $found[] = $this->wrap($listener, false);
                }
            }
        }

        foreach ($this->wildcards as $pattern => $listeners) {
            if (fnmatch($pattern, $event)) {
                foreach ($listeners as $listener) {
                    $found[] = $this->wrap($listener, true);
                }
            }
        }

        return $found;
    }

    private function wrap(mixed $listener, bool $wildcard): Closure
    {
        return function (string $event, array $payload) use ($listener, $wildcard) {
            $callable = $this->resolve($listener);
            $args = $wildcard ? [$event, $payload] : $payload;

            // listener koji implementira ShouldQueue ide u red umjesto da se izvrši u requestu
            if (is_array($callable) && $callable[0] instanceof ShouldQueue) {
                $this->container->make(QueueManager::class)->push(CallQueuedListener::for($callable[0], $callable[1], $args));

                return null;
            }

            return $callable(...$args);
        };
    }

    private function resolve(mixed $listener): callable
    {
        if (is_string($listener) && !is_callable($listener)) {
            $class = $listener;
            $method = null;

            if (str_contains($listener, '@')) {
                [$class, $method] = explode('@', $listener, 2);
            }

            $instance = $this->container->make($class);

            return [$instance, $method ?? (method_exists($instance, 'handle') ? 'handle' : '__invoke')];
        }

        // [KlasaListenera::class, 'metoda'] => instanca iz containera (autowiring)
        if (is_array($listener) && is_string($listener[0]) && !is_callable($listener)) {
            return [$this->container->make($listener[0]), $listener[1]];
        }

        return $listener;
    }
}
