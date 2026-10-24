<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Models\User;
use App\Requests\StoreUserRequest;
use App\Requests\UpdateUserRequest;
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

    public function store(StoreUserRequest $request): Response
    {
        User::create($request->validated());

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

    public function update(UpdateUserRequest $request, User $user): Response
    {
        $user->update($request->validated());

        return redirect(route('admin.users.index'))->with('success', 'User updated.');
    }

    public function destroy(User $user): Response
    {
        $user->delete();

        return redirect(route('admin.users.index'))->with('success', 'User deleted.');
    }
}
