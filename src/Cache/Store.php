<?php

declare(strict_types=1);

namespace River\Core\Cache;

use Closure;
use stdClass;

abstract class Store
{
    /** ttl u sekundama, 0 = zauvijek */
    abstract public function put(string $key, mixed $value, int $ttl = 0): void;

    abstract public function get(string $key, mixed $default = null): mixed;

    abstract public function forget(string $key): void;

    abstract public function flush(): void;

    /** Atomarno povećanje. TTL se postavlja samo pri kreiranju ključa (fiksni prozor). */
    abstract public function increment(string $key, int $amount = 1, int $ttl = 0): int;

    /** Preostale sekunde, ili null ako ključ ne postoji ili nema isteka. */
    abstract public function ttl(string $key): ?int;

    public function has(string $key): bool
    {
        $miss = new stdClass();

        return $this->get($key, $miss) !== $miss;
    }

    public function pull(string $key, mixed $default = null): mixed
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    public function remember(string $key, int $ttl, Closure $callback): mixed
    {
        $miss = new stdClass();
        $value = $this->get($key, $miss);

        if ($value !== $miss) {
            return $value;
        }

        $value = $callback();
        $this->put($key, $value, $ttl);

        return $value;
    }
}
