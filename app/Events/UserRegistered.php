<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\User;
use River\Core\Queue\SerializesModels;

class UserRegistered
{
    use SerializesModels;

    public function __construct(public readonly User $user) {}
}
