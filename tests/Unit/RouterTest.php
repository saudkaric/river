<?php

declare(strict_types=1);

namespace Tests\Unit;

use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use River\Core\Container\Container;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Middleware;
use River\Core\Routing\Router;
use Tests\Support\FakeModel;

class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->router = new Router(new Container());
        Recorder::$log = [];
    }

    private function send(string $uri, string $method = 'GET'): Response
    {
        return $this->router->dispatch(new Request($method, $uri));
    }

    private function caught(string $uri, string $method = 'GET'): ?HttpException
    {
        try {
            $this->send($uri, $method);
        } catch (HttpException $e) {
            return $e;
        }

        return null;
    }

    public function testStaticRoute(): void
    {
        $this->router->get('/hello', fn() => 'hi');

        $this->assertSame('hi', $this->send('/hello')->getContent());
    }

    public function testArraysBecomeJsonAndParametersAreCast(): void
    {
        $this->router->get('/users/{id}', fn(int $id) => ['id' => $id]);

        $response = $this->send('/users/5');

        $this->assertSame('{"id":5}', $response->getContent());
        $this->assertSame('application/json', $response->getHeaders()['Content-Type']);
    }

    public function testNotFound(): void
    {
        $e = $this->caught('/nope');

        $this->assertNotNull($e);
        $this->assertSame(404, $e->status());
    }

    public function testMethodNotAllowedListsAllowedMethods(): void
    {
        $this->router->post('/submit', fn() => 'ok');

        $e = $this->caught('/submit');

        $this->assertNotNull($e);
        $this->assertSame(405, $e->status());
        $this->assertSame('POST', $e->headers()['Allow']);
    }

    public function testNestedGroupsCombinePrefixAndNames(): void
    {
        $this->router->group(['prefix' => 'admin', 'name' => 'admin.'], function () {
            $this->router->group(['prefix' => 'users', 'name' => 'users.'], function () {
                $this->router->get('/{id}', fn(string $id) => "user $id")->name('show');
            });
        });

        $this->assertSame('user 7', $this->send('/admin/users/7')->getContent());
        $this->assertSame('/admin/users/7', $this->router->url('admin.users.show', ['id' => 7]));
    }

    public function testMiddlewareRunsInOrderAndCanModifyResponse(): void
    {
        $this->router->group(['middleware' => [OuterMiddleware::class]], function () {
            $this->router->get('/x', function () {
                Recorder::$log[] = 'handler';

                return 'ok';
            })->middleware(InnerMiddleware::class);
        });

        $response = $this->send('/x');

        $this->assertSame(
            ['outer:before', 'inner:before', 'handler', 'inner:after', 'outer:after'],
            Recorder::$log
        );
        $this->assertSame('1', $response->getHeaders()['X-Inner']);
    }

    public function testRouteModelBinding(): void
    {
        $this->router->get('/models/{model}', fn(FakeModel $model) => ['key' => $model->key]);

        $this->assertSame('{"key":1}', $this->send('/models/1')->getContent());
        $this->assertSame(404, $this->caught('/models/2')?->status());
    }

    public function testResourceRegistersAllRoutes(): void
    {
        $this->router->resource('posts', PostController::class);

        $names = array_values(array_filter(array_map(fn($row) => $row[1]->name, $this->router->all())));
        sort($names);

        $this->assertSame(
            ['posts.create', 'posts.destroy', 'posts.edit', 'posts.index', 'posts.show', 'posts.store', 'posts.update'],
            $names
        );
        $this->assertCount(8, $this->router->all());   // +1 za PATCH
    }

    public function testResourceOnlyAndExcept(): void
    {
        $this->router->resource('a', PostController::class, ['only' => ['index', 'show']]);
        $this->assertCount(2, $this->router->all());

        $other = new Router(new Container());
        $other->resource('b', PostController::class, ['except' => ['update', 'destroy']]);
        $this->assertCount(5, $other->all());
    }

    public function testCreateIsNotSwallowedByShow(): void
    {
        $this->router->resource('posts', PostController::class, ['only' => ['index', 'create', 'show']]);

        $this->assertSame('create', $this->send('/posts/create')->getContent());
        $this->assertSame('show 5', $this->send('/posts/5')->getContent());
        $this->assertSame('/posts/5', $this->router->url('posts.show', ['post' => 5]));
    }

    public function testUrlGeneration(): void
    {
        $this->router->get('/users', fn() => '')->name('users.index');
        $this->router->get('/users/{user}', fn() => '')->name('users.show');

        $this->assertSame('/users', $this->router->url('users.index'));
        $this->assertSame('/users?page=2', $this->router->url('users.index', ['page' => 2]));
        $this->assertSame('/users/a%20b', $this->router->url('users.show', ['user' => 'a b']));
        $this->assertSame('/users/9', $this->router->url('users.show', ['user' => new FakeModel(9)]));
    }

    public function testUrlThrowsForMissingParameterOrUnknownRoute(): void
    {
        $this->router->get('/users/{user}', fn() => '')->name('users.show');

        try {
            $this->router->url('users.show');
            $this->fail('Missing parameter was not detected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        $this->router->url('nope');
    }
}

class Recorder
{
    public static array $log = [];
}

class OuterMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        Recorder::$log[] = 'outer:before';
        $response = $next($request);
        Recorder::$log[] = 'outer:after';

        return $response;
    }
}

class InnerMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        Recorder::$log[] = 'inner:before';
        $response = $next($request);
        Recorder::$log[] = 'inner:after';

        return $response->header('X-Inner', '1');
    }
}

class PostController
{
    public function index(): string  { return 'index'; }
    public function create(): string { return 'create'; }
    public function show(string $post): string { return 'show ' . $post; }
}
