<?php

declare(strict_types=1);

namespace Tests\Support;

class GatePostPolicy
{
    public static int $made = 0;

    public function __construct()
    {
        self::$made++;
    }

    public function before(?object $user, string $ability): ?bool
    {
        return $user?->admin === true ? true : null;
    }

    public function view(?object $user, GatePost $post): bool
    {
        return $post->published || ($user !== null && $user->id === $post->user_id);
    }

    public function update(object $user, GatePost $post): bool
    {
        return $user->id === $post->user_id;
    }

    public function create(object $user): bool
    {
        return $user->id > 0;
    }

    public function viewAny(object $user): bool
    {
        return true;
    }

    private function secret(object $user, GatePost $post): bool
    {
        return true;
    }
}
