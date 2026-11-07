<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\User;
use App\Requests\StoreUserRequest;
use App\Requests\UpdateUserRequest;
use River\Core\Http\Response;
use River\Core\Pagination\Paginator;

class UserController
{
    public function index(): Paginator
    {
        return User::latest()->paginate(10);
    }

    public function store(StoreUserRequest $request): Response
    {
        return Response::json(User::create($request->validated()), 201);
    }

    public function show(User $user): User
    {
        return $user->load('posts', 'roles');
    }

    public function update(UpdateUserRequest $request, User $user): User
    {
        $user->update($request->validated());

        return $user;
    }

    public function destroy(User $user): Response
    {
        $user->delete();

        return new Response('', 204);
    }
}
