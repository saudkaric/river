<?php

declare(strict_types=1);

namespace River\Core\Routing;

use Closure;

class RouteDefinition
{
    public array $middleware = [];

    public function __construct(
        public readonly string $regex,
        public readonly Closure|array $handler,
    ) {}

    public function middleware(string|array $middleware): static
    {
        $this->middleware = [...$this->middleware, ...(array) $middleware];

        return $this;
    }
}
