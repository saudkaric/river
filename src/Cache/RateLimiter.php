<?php

declare(strict_types=1);

namespace River\Core\Cache;

class RateLimiter
{
    public function __construct(private Store $store) {}

    public function attempts(string $key): int
    {
        return (int) $this->store->get($key, 0);
    }

    public function tooManyAttempts(string $key, int $maxAttempts): bool
    {
        return $this->attempts($key) >= $maxAttempts;
    }

    /** Fiksni prozor: odbrojavanje počinje od prvog pokušaja. */
    public function hit(string $key, int $decaySeconds = 60): int
    {
        return $this->store->increment($key, 1, $decaySeconds);
    }

    public function remaining(string $key, int $maxAttempts): int
    {
        return max(0, $maxAttempts - $this->attempts($key));
    }

    public function availableIn(string $key): int
    {
        return $this->store->ttl($key) ?? 0;
    }

    public function clear(string $key): void
    {
        $this->store->forget($key);
    }
}
