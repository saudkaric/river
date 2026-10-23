<?php

declare(strict_types=1);

namespace River\Core\Routing;

use Closure;
use River\Core\Container\Container;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Pipeline;
use JsonSerializable;

class Router
{
    /** @var array<string, RouteDefinition[]> */
    private array $routes = [];

    public function __construct(private Container $container) {}

    public function add(string $method, string $path, Closure|array $handler): RouteDefinition
    {
        $path = '/' . trim($path, '/');
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $path) . '$#';

        return $this->routes[$method][] = new RouteDefinition($regex, $handler);
    }

    public function get(string $path, Closure|array $handler): RouteDefinition    { return $this->add('GET', $path, $handler); }
    public function post(string $path, Closure|array $handler): RouteDefinition   { return $this->add('POST', $path, $handler); }
    public function put(string $path, Closure|array $handler): RouteDefinition     { return $this->add('PUT', $path, $handler); }
    public function patch(string $path, Closure|array $handler): RouteDefinition   { return $this->add('PATCH', $path, $handler); }
    public function delete(string $path, Closure|array $handler): RouteDefinition  { return $this->add('DELETE', $path, $handler); }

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
