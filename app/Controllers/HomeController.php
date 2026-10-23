<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use River\Core\Http\Request;
use River\Core\Http\Response;

class HomeController
{
    public function index(Request $request): Response
    {
        return view('home', ['name' => 'Saud', 'items' => User::latest()->get()]);
    }

    public function about(Request $request): string
    {
        return 'About page';
    }

    public function hello(string $name): string
    {
        return "Hello, {$name}!";
    }
}
