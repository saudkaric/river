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

        return view('users.index', ['users' => User::latest()->get()]);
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

    public function show(int $id): User
    {
        return User::findOrFail($id);
    }

    public function edit(int $id): Response
    {
        return view('users.edit', ['user' => User::findOrFail($id)]);
    }

    public function update(Request $request, int $id): Response
    {
        $user = User::findOrFail($id);

        $data = $request->validate([
            'name'  => 'required|string|min:2|max:100',
            'email' => "required|email|max:150|unique:users,email,{$id}",
        ]);

        $user->update($data);

        return redirect(route('admin.users.index'))->with('success', 'User updated.');
    }

    public function destroy(int $id): Response
    {
        User::findOrFail($id)->delete();

        return redirect(route('admin.users.index'))->with('success', 'User deleted.');
    }
}
