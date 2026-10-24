<?php

declare(strict_types=1);

namespace River\Core\Routing;

use Closure;
use InvalidArgumentException;
use JsonSerializable;
use River\Core\Container\Container;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Pipeline;

class Router
{
    private const RESOURCE_ACTIONS = ['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'];

    /** @var array<string, RouteDefinition[]> */
    private array $routes = [];

    /** @var array<int, array{prefix: string, middleware: array, name: string}> */
    private array $groupStack = [];

    public function __construct(private Container $container) {}

    // ---------- registracija ----------

    public function add(string $method, string $path, Closure|array $handler): RouteDefinition
    {
        $group = $this->currentGroup();

        $path = '/' . trim($group['prefix'] . '/' . trim($path, '/'), '/');
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $path) . '$#';

        $route = new RouteDefinition($path, $regex, $handler, $group['name']);
        $route->middleware($group['middleware']);

        return $this->routes[$method][] = $route;
    }

    public function get(string $path, Closure|array $handler): RouteDefinition    { return $this->add('GET', $path, $handler); }
    public function post(string $path, Closure|array $handler): RouteDefinition   { return $this->add('POST', $path, $handler); }
    public function put(string $path, Closure|array $handler): RouteDefinition     { return $this->add('PUT', $path, $handler); }
    public function patch(string $path, Closure|array $handler): RouteDefinition   { return $this->add('PATCH', $path, $handler); }
    public function delete(string $path, Closure|array $handler): RouteDefinition  { return $this->add('DELETE', $path, $handler); }

    /**
     * Route::group(['prefix' => 'admin', 'middleware' => [X::class], 'name' => 'admin.'], function () { ... });
     */
    public function group(array $attributes, Closure $callback): void
    {
        $parent = $this->currentGroup();

        $this->groupStack[] = [
            'prefix'     => trim($parent['prefix'] . '/' . trim((string) ($attributes['prefix'] ?? ''), '/'), '/'),
            'middleware' => [...$parent['middleware'], ...(array) ($attributes['middleware'] ?? [])],
            'name'       => $parent['name'] . ($attributes['name'] ?? ''),
        ];

        try {
            $callback($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /**
     * Route::resource('users', UserController::class, ['only' => ['index', 'show']]);
     * Imena: users.index, users.create ... Parametar je {user} (jednina), pa radi route model binding.
     * Drugo ime parametra: ['parameter' => 'member'].
     */
    public function resource(string $name, string $controller, array $options = []): void
    {
        $name = trim($name, '/');
        $base = str_replace('/', '.', $name);
        $param = $options['parameter'] ?? $this->singular(basename($name));
        $item = "/$name/{" . $param . '}';

        $actions = array_diff(
            (array) ($options['only'] ?? self::RESOURCE_ACTIONS),
            (array) ($options['except'] ?? [])
        );

        // "create" mora ići prije "show", inače parametar guta riječ "create"
        $routes = [
            'index'   => ['get',    "/$name"],
            'create'  => ['get',    "/$name/create"],
            'store'   => ['post',   "/$name"],
            'show'    => ['get',    $item],
            'edit'    => ['get',    "$item/edit"],
            'update'  => ['put',    $item],
            'destroy' => ['delete', $item],
        ];

        foreach ($routes as $action => [$verb, $path]) {
            if (in_array($action, $actions, true)) {
                $this->$verb($path, [$controller, $action])->name("$base.$action");
            }
        }

        if (in_array('update', $actions, true)) {
            $this->patch($item, [$controller, 'update']);
        }
    }

    private function singular(string $word): string
    {
        return match (true) {
            str_ends_with($word, 'ies')                    => substr($word, 0, -3) . 'y',
            (bool) preg_match('/(s|x|z|ch|sh)es$/', $word) => substr($word, 0, -2),
            str_ends_with($word, 's')                      => substr($word, 0, -1),
            default                                        => $word,
        };
    }

    private function currentGroup(): array
    {
        return end($this->groupStack) ?: ['prefix' => '', 'middleware' => [], 'name' => ''];
    }

    // ---------- informacije ----------

    /** @return array<int, array{0: string, 1: RouteDefinition}> */
    public function all(): array
    {
        $result = [];

        foreach ($this->routes as $method => $routes) {
            foreach ($routes as $route) {
                $result[] = [$method, $route];
            }
        }

        return $result;
    }

    /** route('users.edit', ['user' => $user, 'tab' => 'a']) => /users/5/edit?tab=a */
    public function url(string $name, array $params = []): string
    {
        foreach ($this->routes as $routes) {
            foreach ($routes as $route) {
                if ($route->name !== $name) {
                    continue;
                }

                $path = preg_replace_callback('#\{(\w+)\}#', function (array $m) use (&$params, $name) {
                    if (!array_key_exists($m[1], $params)) {
                        throw new InvalidArgumentException("Missing parameter [{$m[1]}] for route [$name].");
                    }

                    $value = $params[$m[1]];
                    unset($params[$m[1]]);

                    if ($value instanceof RouteBindable) {
                        $value = $value->getRouteKey();
                    }

                    return rawurlencode((string) $value);
                }, $route->path);

                return $params ? $path . '?' . http_build_query($params) : $path;
            }
        }

        throw new InvalidArgumentException("Route [$name] not defined.");
    }

    // ---------- dispatch ----------

    public function dispatch(Request $request): Response
    {
        $uri = $request->uri();

        foreach ($this->routes[$request->method()] ?? [] as $route) {
            if (preg_match($route->regex, $uri, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

                return (new Pipeline($this->container))->send(
                    $request,
                    $route->middleware,
                    fn(Request $request) => $this->run($route, $request, $params)
                );
            }
        }

        // ruta postoji, ali za drugi HTTP metod
        $allowed = [];

        foreach ($this->routes as $method => $routes) {
            foreach ($routes as $route) {
                if (preg_match($route->regex, $uri)) {
                    $allowed[] = $method;
                    break;
                }
            }
        }

        if ($allowed) {
            throw new HttpException(405, 'Method Not Allowed', ['Allow' => implode(', ', $allowed)]);
        }

        throw new HttpException(404, 'Not Found');
    }

    private function run(RouteDefinition $route, Request $request, array $params): Response
    {
        $request->setRouteParams($params);
        $this->container->instance(Request::class, $request);

        $result = $this->container->call($route->handler, $params);

        return match (true) {
            $result instanceof Response         => $result,
            is_array($result)                   => Response::json($result),
            $result instanceof JsonSerializable => Response::json($result),
            default                             => new Response((string) $result),
        };
    }
}
