<?php

declare(strict_types=1);

namespace River\Core\Database\Relations;

class HasOne extends HasMany
{
    public function getResults(): mixed
    {
        return $this->query->first();
    }

    protected function wrap(array $items): mixed
    {
        return $items[0] ?? null;
    }
}
