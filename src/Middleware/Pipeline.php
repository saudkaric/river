<?php

declare(strict_types=1);

namespace River\Core\Middleware;

use Closure;
use River\Core\Container\Container;
use River\Core\Http\Request;
use River\Core\Http\Response;

class Pipeline
{
    public function __construct(private Container $container) {}

    public function send(Request $request, array $middleware, Closure $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($middleware),
            fn(Closure $next, string|Middleware $m) => function (Request $request) use ($m, $next): Response {
                $instance = is_string($m) ? $this->container->make($m) : $m;

                return $instance->handle($request, $next);
            },
            $destination
        );

        return $pipeline($request);
    }
}
