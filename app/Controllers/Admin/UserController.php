<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use River\Core\Http\Request;

class UserController
{
    public function index(Request $request): string
    {
        return 'UserController';
    }
}
