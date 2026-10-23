<?php

declare(strict_types=1);

namespace River\Core\Routing;

/**
 * @method static RouteDefinition get(string $path, \Closure|array $handler)
 * @method static RouteDefinition post(string $path, \Closure|array $handler)
 * @method static RouteDefinition put(string $path, \Closure|array $handler)
 * @method static RouteDefinition patch(string $path, \Closure|array $handler)
 * @method static RouteDefinition delete(string $path, \Closure|array $handler)
 * @method static void group(array $attributes, \Closure $callback)
 * @method static void resource(string $name, string $controller, array $options = [])
 */
class Route
{
    private static Router $router;

    public static function setRouter(Router $router): void
    {
        self::$router = $router;
    }

    public static function __callStatic(string $name, array $args): mixed
    {
        return self::$router->$name(...$args);
    }
}
