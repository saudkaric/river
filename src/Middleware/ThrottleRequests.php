<?php

declare(strict_types=1);

namespace River\Core\Middleware;

use Closure;
use River\Core\Cache\RateLimiter;
use River\Core\Exceptions\HttpException;
use River\Core\Http\Request;
use River\Core\Http\Response;

class ThrottleRequests implements Middleware
{
    public function __construct(private RateLimiter $limiter) {}

    /**
     * with(5, 1)             => 5 zahtjeva u minuti, zaseban brojač po ruti
     * with(60, 1, 'api-user') => zajednički brojač za sve rute sa istim scope-om (bez zareza u imenu)
     */
    public static function with(int $maxAttempts, int $decayMinutes = 1, ?string $scope = null): string
    {
        return static::class . ':' . $maxAttempts . ',' . $decayMinutes . ($scope !== null ? ',' . $scope : '');
    }

    public function handle(
        Request $request,
        Closure $next,
        string|int $maxAttempts = 60,
        string|int $decayMinutes = 1,
        ?string $scope = null,
    ): Response {
        $max = max(1, (int) $maxAttempts);
        $decay = max(1, (int) $decayMinutes) * 60;

        $user = auth()->resolvedUser();
        $identity = $user !== null ? 'user:' . $user->getRouteKey() : 'ip:' . $request->ip();

        $key = 'throttle:' . sha1($identity . '|' . ($scope ?? $request->method() . '|' . $request->uri()));

        if ($this->limiter->tooManyAttempts($key, $max)) {
            throw new HttpException(429, 'Too Many Requests', [
                'Retry-After'           => (string) $this->limiter->availableIn($key),
                'X-RateLimit-Limit'     => (string) $max,
                'X-RateLimit-Remaining' => '0',
            ]);
        }

        $this->limiter->hit($key, $decay);

        return $next($request)
            ->header('X-RateLimit-Limit', (string) $max)
            ->header('X-RateLimit-Remaining', (string) $this->limiter->remaining($key, $max));
    }
}
