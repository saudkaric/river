<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Middleware;

class Authenticate implements Middleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (auth()->check()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            throw new HttpException(401, 'Unauthenticated.');
        }

        if ($request->method() === 'GET') {
            session()->put('intended', $request->uri());
        }

        return redirect('/login');
    }
}
