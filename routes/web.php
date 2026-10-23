<?php

use River\Core\Routing\Route;
use App\Controllers\HomeController;


Route::get('/', [HomeController::class, 'index']);
Route::get('/about', [HomeController::class, 'about']);


use App\Models\User;
use River\Core\Http\Request;

Route::get('/demo/users', fn() => view('demo.users', ['users' => User::latest()->get()]));

Route::get('/demo/users/create', fn() => view('demo.create'));

Route::post('/demo/users', function (Request $request) {
    $data = $request->validate([
        'name'  => 'required|string|min:2|max:100',
        'email' => 'required|email|max:150|unique:users,email',
    ]);

    User::create($data);

    return redirect('/demo/users')->with('success', 'User created.');
});

Route::get('/demo/users/{id}/edit', fn(int $id) => view('demo.edit', ['user' => User::findOrFail($id)]));

Route::put('/demo/users/{id}', function (Request $request, int $id) {
    $user = User::findOrFail($id);

    $data = $request->validate([
        'name'  => 'required|string|min:2|max:100',
        'email' => "required|email|max:150|unique:users,email,{$id}",
    ]);

    $user->update($data);

    return redirect('/demo/users')->with('success', 'User updated.');
});

Route::delete('/demo/users/{id}', function (int $id) {
    User::findOrFail($id)->delete();

    return redirect('/demo/users')->with('success', 'User deleted.');
});
