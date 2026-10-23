<?php

declare(strict_types=1);

namespace River\Core\Routing;

interface RouteBindable
{
    /** Vrijednost koja ide u URL (npr. id ili slug). */
    public function getRouteKey(): int|string;

    /** Učitava model iz vrijednosti u URL-u, ili null (=> 404). */
    public static function resolveRouteBinding(int|string $value): ?static;
}
