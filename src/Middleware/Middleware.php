<?php

declare(strict_types=1);

namespace River\Core\Middleware;

use Closure;
use River\Core\Http\Request;
use River\Core\Http\Response;

interface Middleware
{
    public function handle(Request $request, Closure $next): Response;
}
