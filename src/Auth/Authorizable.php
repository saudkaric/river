<?php

declare(strict_types=1);

namespace River\Core\Auth;

/** Za korisnički model: $user->can('update', $note) */
trait Authorizable
{
    public function can(string $ability, mixed ...$arguments): bool
    {
        return app(Gate::class)->forUser($this)->check($ability, ...$arguments);
    }

    public function cannot(string $ability, mixed ...$arguments): bool
    {
        return !$this->can($ability, ...$arguments);
    }
}
