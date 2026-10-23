<?php

declare(strict_types=1);

namespace River\Core\Middleware;

use Closure;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Session\Session;

class StartSession implements Middleware
{
    public function __construct(private Session $session) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->session->start();

        return $next($request);
    }
}
