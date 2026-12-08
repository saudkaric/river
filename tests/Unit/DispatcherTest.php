<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Container\Container;
use River\Core\Events\Dispatcher;

interface DispatcherTestMarker {}

class DispatcherTestEvent
{
    public function __construct(public string $value = 'x') {}
}

class DispatcherTestChildEvent extends DispatcherTestEvent implements DispatcherTestMarker {}

class DispatcherTestRecorder
{
    public static array $calls = [];
}

class DispatcherTestListener
{
    public function handle(DispatcherTestEvent $event): string
    {
        DispatcherTestRecorder::$calls[] = 'handle:' . $event->value;

        return 'handled';
    }

    public function other(DispatcherTestEvent $event): void
    {
        DispatcherTestRecorder::$calls[] = 'other:' . $event->value;
    }
}

class DispatcherTestInvokable
{
    public function __invoke(string $name): void
    {
        DispatcherTestRecorder::$calls[] = 'invoked:' . $name;
    }
}

class DispatcherTestDependency
{
    public string $label = 'injected';
}

class DispatcherTestNeedsDependency
{
    public function __construct(private DispatcherTestDependency $dependency) {}

    public function handle(): string
    {
        return $this->dependency->label;
    }
}

class DispatcherTest extends TestCase
{
    private Dispatcher $events;

    protected function setUp(): void
    {
        parent::setUp();

        DispatcherTestRecorder::$calls = [];
        $this->events = new Dispatcher(new Container());
    }

    public function testClosureListenerReceivesPayloadForStringEvents(): void
    {
        $received = [];
        $this->events->listen('user.deleted', function (int $id, string $name) use (&$received) {
            $received = [$id, $name];
        });

        $this->events->dispatch('user.deleted', [5, 'Saud']);

        $this->assertSame([5, 'Saud'], $received);
    }

    public function testObjectEventIsPassedToListener(): void
    {
        $received = null;
        $this->events->listen(DispatcherTestEvent::class, function (DispatcherTestEvent $e) use (&$received) {
            $received = $e;
        });

        $event = new DispatcherTestEvent('hello');
        $this->events->dispatch($event);

        $this->assertSame($event, $received);
    }

    public function testClassListenerUsesHandleAndIsBuiltByContainer(): void
    {
        $this->events->listen(DispatcherTestEvent::class, DispatcherTestListener::class);

        $responses = $this->events->dispatch(new DispatcherTestEvent('a'));

        $this->assertSame(['handle:a'], DispatcherTestRecorder::$calls);
        $this->assertSame(['handled'], $responses);
    }

    public function testClassAtMethodNotation(): void
    {
        $this->events->listen(DispatcherTestEvent::class, DispatcherTestListener::class . '@other');

        $this->events->dispatch(new DispatcherTestEvent('b'));

        $this->assertSame(['other:b'], DispatcherTestRecorder::$calls);
    }

    public function testClassAndMethodArray(): void
    {
        $this->events->listen(DispatcherTestEvent::class, [DispatcherTestListener::class, 'other']);

        $this->events->dispatch(new DispatcherTestEvent('c'));

        $this->assertSame(['other:c'], DispatcherTestRecorder::$calls);
    }

    public function testInvokableClassListener(): void
    {
        $this->events->listen('ping', DispatcherTestInvokable::class);

        $this->events->dispatch('ping', ['pong']);

        $this->assertSame(['invoked:pong'], DispatcherTestRecorder::$calls);
    }

    public function testListenerDependenciesAreAutowired(): void
    {
        $this->events->listen('x', DispatcherTestNeedsDependency::class);

        $this->assertSame(['injected'], $this->events->dispatch('x'));
    }

    public function testListenersRunInRegistrationOrder(): void
    {
        $order = [];
        $this->events->listen('e', function () use (&$order) { $order[] = 1; });
        $this->events->listen('e', function () use (&$order) { $order[] = 2; });
        $this->events->listen('e', function () use (&$order) { $order[] = 3; });

        $this->events->dispatch('e');

        $this->assertSame([1, 2, 3], $order);
    }

    public function testFalseStopsPropagationAndIsReported(): void
    {
        $order = [];
        $this->events->listen('e', function () use (&$order) { $order[] = 1; });
        $this->events->listen('e', function () use (&$order) { $order[] = 2; return false; });
        $this->events->listen('e', function () use (&$order) { $order[] = 3; });

        $responses = $this->events->dispatch('e');

        $this->assertSame([1, 2], $order);
        $this->assertSame([false], $responses);
    }

    public function testNullResponsesAreOmittedAndOthersKept(): void
    {
        $this->events->listen('e', fn() => null);
        $this->events->listen('e', fn() => 'a');
        $this->events->listen('e', fn() => 0);

        $this->assertSame(['a', 0], $this->events->dispatch('e'));
    }

    public function testDispatchWithoutListenersReturnsEmptyArray(): void
    {
        $this->assertSame([], $this->events->dispatch('nobody.listens'));
        $this->assertSame([], $this->events->dispatch(new DispatcherTestEvent()));
    }

    public function testListeningToSeveralEventsAtOnce(): void
    {
        $count = 0;
        $this->events->listen(['a', 'b'], function () use (&$count) { $count++; });

        $this->events->dispatch('a');
        $this->events->dispatch('b');

        $this->assertSame(2, $count);
    }

    public function testWildcardListenerReceivesEventNameAndPayload(): void
    {
        $seen = [];
        $this->events->listen('user.*', function (string $event, array $payload) use (&$seen) {
            $seen[] = [$event, $payload];
        });

        $this->events->dispatch('user.created', [1]);
        $this->events->dispatch('user.deleted', [2]);
        $this->events->dispatch('post.created', [3]);

        $this->assertSame([['user.created', [1]], ['user.deleted', [2]]], $seen);
    }

    public function testStarMatchesEverything(): void
    {
        $count = 0;
        $this->events->listen('*', function () use (&$count) { $count++; });

        $this->events->dispatch('a');
        $this->events->dispatch(new DispatcherTestEvent());

        $this->assertSame(2, $count);
    }

    public function testParentClassAndInterfaceListenersAlsoFire(): void
    {
        $seen = [];
        $this->events->listen(DispatcherTestEvent::class, function () use (&$seen) { $seen[] = 'parent'; });
        $this->events->listen(DispatcherTestMarker::class, function () use (&$seen) { $seen[] = 'interface'; });
        $this->events->listen(DispatcherTestChildEvent::class, function () use (&$seen) { $seen[] = 'own'; });

        $this->events->dispatch(new DispatcherTestChildEvent());

        $this->assertSame(['own', 'parent', 'interface'], $seen);
    }

    public function testParentEventDoesNotTriggerChildListeners(): void
    {
        $fired = false;
        $this->events->listen(DispatcherTestChildEvent::class, function () use (&$fired) { $fired = true; });

        $this->events->dispatch(new DispatcherTestEvent());

        $this->assertFalse($fired);
    }

    public function testHasListenersAndForget(): void
    {
        $this->assertFalse($this->events->hasListeners('e'));

        $this->events->listen('e', fn() => null);
        $this->events->listen('w.*', fn() => null);

        $this->assertTrue($this->events->hasListeners('e'));
        $this->assertTrue($this->events->hasListeners('w.anything'));

        $this->events->forget('e');
        $this->events->forget('w.*');

        $this->assertFalse($this->events->hasListeners('e'));
        $this->assertFalse($this->events->hasListeners('w.anything'));
    }
}
