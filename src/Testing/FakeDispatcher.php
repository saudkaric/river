<?php

declare(strict_types=1);

namespace River\Core\Testing;

use PHPUnit\Framework\Assert;
use River\Core\Container\Container;
use River\Core\Events\Dispatcher;

/** Pamti događaje umjesto da zove listenere. Sve ostalo (listen, forget...) ide na pravi dispatcher. */
class FakeDispatcher extends Dispatcher
{
    /** @var array<int, array{event: string, payload: array}> */
    public array $dispatched = [];

    /** @param string[] $only ako nije prazno, samo ti događaji se hvataju, ostali idu na pravi dispatcher */
    public function __construct(Container $container, private Dispatcher $real, private array $only = [])
    {
        parent::__construct($container);
    }

    public function listen(string|array $events, mixed $listener): void
    {
        $this->real->listen($events, $listener);
    }

    public function hasListeners(string $event): bool
    {
        return $this->real->hasListeners($event);
    }

    public function forget(string $event): void
    {
        $this->real->forget($event);
    }

    public function dispatch(string|object $event, array $payload = []): array
    {
        $name = is_object($event) ? $event::class : $event;

        if ($this->only !== [] && !in_array($name, $this->only, true)) {
            return $this->real->dispatch($event, $payload);
        }

        $this->dispatched[] = ['event' => $name, 'payload' => is_object($event) ? [$event] : $payload];

        return [];
    }

    /** @return array<int, array> payload svakog dispatch-a tog događaja */
    public function dispatchedEvents(string $event): array
    {
        return array_values(array_map(
            fn($d) => $d['payload'],
            array_filter($this->dispatched, fn($d) => $d['event'] === $event)
        ));
    }

    /** assertDispatched(UserRegistered::class, fn(UserRegistered $e) => $e->user->id === 5) */
    public function assertDispatched(string $event, ?callable $callback = null): static
    {
        $matches = $this->dispatchedEvents($event);

        Assert::assertNotEmpty($matches, "Event [$event] was not dispatched.");

        if ($callback !== null) {
            $passed = array_filter($matches, fn(array $payload) => $callback(...$payload));

            Assert::assertNotEmpty($passed, "Event [$event] was dispatched, but not with the expected payload.");
        }

        return $this;
    }

    public function assertDispatchedTimes(string $event, int $times): static
    {
        Assert::assertCount($times, $this->dispatchedEvents($event));

        return $this;
    }

    public function assertNotDispatched(string $event): static
    {
        Assert::assertEmpty($this->dispatchedEvents($event), "Event [$event] should not have been dispatched.");

        return $this;
    }

    public function assertNothingDispatched(): static
    {
        Assert::assertSame([], $this->dispatched, 'Expected no events to be dispatched.');

        return $this;
    }
}
