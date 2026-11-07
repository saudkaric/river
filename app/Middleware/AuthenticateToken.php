<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use River\Core\Auth\ApiTokenManager;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Middleware\Middleware;

class AuthenticateToken implements Middleware
{
    public function __construct(private ApiTokenManager $tokens) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        $user = $token === null ? null : $this->tokens->userFor($token);

        if ($user === null) {
            throw new HttpException(401, 'Unauthenticated.', ['WWW-Authenticate' => 'Bearer']);
        }

        auth()->setUser($user);

        return $next($request);
    }
}
