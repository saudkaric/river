<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Middleware;

class CheckAge implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
