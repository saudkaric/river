<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use River\Core\Container\Container;
use River\Core\Exceptions\HttpException;
use RuntimeException;
use Tests\Support\FakeModel;

class ContainerTest extends TestCase
{
    public function testAutowiresConstructorDependencies(): void
    {
        $car = (new Container())->make(Car::class);

        $this->assertInstanceOf(Engine::class, $car->engine);
    }

    public function testBindReturnsNewInstanceEachTime(): void
    {
        $container = new Container();
        $container->bind(Engine::class);

        $this->assertNotSame($container->make(Engine::class), $container->make(Engine::class));
    }

    public function testSingletonReturnsSameInstance(): void
    {
        $container = new Container();
        $container->singleton(Engine::class);

        $this->assertSame($container->make(Engine::class), $container->make(Engine::class));
    }

    public function testInterfaceCanBeBoundToImplementation(): void
    {
        $container = new Container();
        $container->bind(Greeter::class, EnglishGreeter::class);

        $this->assertSame('hello', $container->make(Greeter::class)->greet());
    }

    public function testClosureBinding(): void
    {
        $container = new Container();
        $container->bind('engine', fn() => new Engine());

        $this->assertInstanceOf(Engine::class, $container->make('engine'));
    }

    public function testInstanceAndHas(): void
    {
        $container = new Container();
        $engine = new Engine();

        $this->assertFalse($container->has(Engine::class));

        $container->instance(Engine::class, $engine);

        $this->assertTrue($container->has(Engine::class));
        $this->assertSame($engine, $container->make(Engine::class));

        $container->bind(Greeter::class, EnglishGreeter::class);
        $this->assertTrue($container->has(Greeter::class));
    }

    public function testCallAutowiresAndCastsRouteParameters(): void
    {
        [$id, $engine] = (new Container())->call(fn(int $id, Engine $engine) => [$id, $engine], ['id' => '42']);

        $this->assertSame(42, $id);
        $this->assertInstanceOf(Engine::class, $engine);
    }

    public function testCallMethodOnClass(): void
    {
        $result = (new Container())->call([Car::class, 'describe'], ['suffix' => '?']);

        $this->assertSame('car?', $result);
    }

    public function testUnresolvableParameterThrows(): void
    {
        $this->expectException(RuntimeException::class);

        (new Container())->make(NeedsString::class);
    }

    public function testUnboundInterfaceThrows(): void
    {
        $this->expectException(RuntimeException::class);

        (new Container())->make(Greeter::class);
    }

    public function testRouteBindingResolvesModel(): void
    {
        $key = (new Container())->call(fn(FakeModel $model) => $model->key, ['model' => '1']);

        $this->assertSame(1, $key);
    }

    public function testRouteBindingThrows404WhenModelIsMissing(): void
    {
        try {
            (new Container())->call(fn(FakeModel $model) => $model->key, ['model' => '2']);
            $this->fail('HttpException was not thrown.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->status());
        }
    }
}

class Engine {}

class Car
{
    public function __construct(public Engine $engine) {}

    public function describe(Engine $engine, string $suffix = '!'): string
    {
        return 'car' . $suffix;
    }
}

interface Greeter
{
    public function greet(): string;
}

class EnglishGreeter implements Greeter
{
    public function greet(): string
    {
        return 'hello';
    }
}

class NeedsString
{
    public function __construct(public string $name) {}
}
