<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use River\Core\Http\Request;
use River\Core\Http\Response;

class UserController
{
    public function index(): Response
    {
        return view('users.index', ['users' => User::latest()->paginate(10)]);
    }

    public function create(): Response
    {
        return view('users.create');
    }

    public function store(Request $request): Response
    {
        $data = $request->validate([
            'name'  => 'required|string|min:2|max:100',
            'email' => 'required|email|max:150|unique:users,email',
        ]);

        User::create($data);

        return redirect(route('admin.users.index'))->with('success', 'User created.');
    }

    public function show(User $user): User
    {
        return $user->load('posts', 'roles');
    }

    public function edit(User $user): Response
    {
        return view('users.edit', ['user' => $user]);
    }

    public function update(Request $request, User $user): Response
    {
        $data = $request->validate([
            'name'  => 'required|string|min:2|max:100',
            'email' => "required|email|max:150|unique:users,email,{$user->id}",
        ]);

        $user->update($data);

        return redirect(route('admin.users.index'))->with('success', 'User updated.');
    }

    public function destroy(User $user): Response
    {
        $user->delete();

        return redirect(route('admin.users.index'))->with('success', 'User deleted.');
    }
}
