<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Middleware;

class TimerMiddleware implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = microtime(true);
        $response = $next($request);

        return $response->header('X-Time-Ms', (string) round((microtime(true) - $start) * 1000, 2));
    }
}
