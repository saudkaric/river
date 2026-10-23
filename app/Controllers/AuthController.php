<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use River\Core\Auth\Auth;
use River\Core\Http\Request;
use River\Core\Http\Response;
use River\Core\Validation\ValidationException;

class AuthController
{
    public function showLogin(): Response
    {
        return view('auth.login');
    }

    public function login(Request $request): Response
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt($credentials)) {
            throw new ValidationException(['email' => ['These credentials do not match our records.']]);
        }

        return redirect(session()->pull('intended', '/dashboard'));
    }

    public function showRegister(): Response
    {
        return view('auth.register');
    }

    public function register(Request $request): Response
    {
        $data = $request->validate([
            'name'     => 'required|string|min:2|max:100',
            'email'    => 'required|email|max:150|unique:users,email',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);

        $user = User::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => password_hash($data['password'], PASSWORD_DEFAULT),
        ]);

        Auth::login($user);

        return redirect('/dashboard');
    }

    public function logout(): Response
    {
        Auth::logout();

        return redirect('/login')->with('success', 'You have been logged out.');
    }
}
