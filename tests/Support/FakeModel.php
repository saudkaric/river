<?php

declare(strict_types=1);

namespace Tests\Support;

use River\Core\Routing\RouteBindable;

/** Model bez baze: samo id 1 se "nalazi". */
class FakeModel implements RouteBindable
{
    public function __construct(public int $key = 0) {}

    public function getRouteKey(): int|string
    {
        return $this->key;
    }

    public static function resolveRouteBinding(int|string $value): ?static
    {
        return (string) $value === '1' ? new static(1) : null;
    }
}
