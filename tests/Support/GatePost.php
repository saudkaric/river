<?php

declare(strict_types=1);

namespace Tests\Support;

class GatePost
{
    public function __construct(public int $user_id = 1, public bool $published = false) {}
}
