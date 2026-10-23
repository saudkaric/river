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
        return view('home', ['name' => auth()->user()->name ?? 'Guest']);
    }

    public function about(Request $request): Response
    {
        return view('about');
    }

    public function hello(string $name): string
    {
        return "Hello, {$name}!";
    }
}
