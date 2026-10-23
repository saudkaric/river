<?php

declare(strict_types=1);

namespace River\Core\Middleware;

use Closure;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Session\Session;

class VerifyCsrfToken implements Middleware
{
    /** Rute bez CSRF provjere, npr. ['webhooks/*']. */
    protected array $except = [];

    public function __construct(private Session $session) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) && !$this->excluded($request)) {
            $token = $request->input('_token') ?? $request->header('X-CSRF-TOKEN');

            if (!is_string($token) || !hash_equals($this->session->token(), $token)) {
                throw new HttpException(419, 'Page Expired');
            }
        }

        return $next($request);
    }

    private function excluded(Request $request): bool
    {
        $path = ltrim($request->uri(), '/');

        foreach ($this->except as $pattern) {
            if (fnmatch(trim($pattern, '/'), $path)) {
                return true;
            }
        }

        return false;
    }
}
