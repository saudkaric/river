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

    /** ->middleware(ThrottleRequests::with(5, 1)) = 5 zahtjeva u 1 minuti */
    public static function with(int $maxAttempts, int $decayMinutes = 1): string
    {
        return static::class . ':' . $maxAttempts . ',' . $decayMinutes;
    }

    public function handle(Request $request, Closure $next, string|int $maxAttempts = 60, string|int $decayMinutes = 1): Response
    {
        $max = max(1, (int) $maxAttempts);
        $decay = max(1, (int) $decayMinutes) * 60;

        $key = 'throttle:' . sha1($request->ip() . '|' . $request->method() . '|' . $request->uri());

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
