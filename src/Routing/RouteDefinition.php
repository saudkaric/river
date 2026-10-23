<?php

declare(strict_types=1);

namespace River\Core\Routing;

use Closure;

class RouteDefinition
{
    public array $middleware = [];
    public ?string $name = null;

    public function __construct(
        public readonly string $path,
        public readonly string $regex,
        public readonly Closure|array $handler,
        private string $namePrefix = '',
    ) {}

    public function middleware(string|array $middleware): static
    {
        $this->middleware = [...$this->middleware, ...(array) $middleware];

        return $this;
    }

    public function name(string $name): static
    {
        $this->name = $this->namePrefix . $name;

        return $this;
    }
}
