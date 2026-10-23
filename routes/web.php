<?php

use River\Core\Routing\Route;
use App\Controllers\AuthController;
use App\Controllers\UserController;
use App\Middleware\Authenticate;
use App\Middleware\RedirectIfAuthenticated;


Route::get('/login', [AuthController::class, 'showLogin'])->middleware(RedirectIfAuthenticated::class)->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware(RedirectIfAuthenticated::class);

Route::get('/register', [AuthController::class, 'showRegister'])->middleware(RedirectIfAuthenticated::class)->name('register');
Route::post('/register', [AuthController::class, 'register'])->middleware(RedirectIfAuthenticated::class);

Route::post('/logout', [AuthController::class, 'logout'])->middleware(Authenticate::class)->name('logout');

Route::get('/dashboard', fn() => view('dashboard'))->middleware(Authenticate::class);


Route::get('/', fn() => view('home', ['name' => auth()->user()->name ?? 'Guest']));

Route::get('/about', fn() => view('about'));


Route::group([
    'prefix'     => 'admin',
    'middleware' => [Authenticate::class],
    'name'       => 'admin.',
], function () {
    Route::get('/', fn() => 'Admin home')->name('home');

    Route::resource('users', UserController::class);
});


use App\Models\Post;
use App\Models\Role;
use App\Models\User;

Route::get('/rel/seed', function () {
    $user = User::first();

    $user->posts()->create(['title' => 'First post', 'body' => 'Hello']);
    $user->posts()->create(['title' => 'Second post']);

    $admin = Role::create(['name' => 'admin']);
    $editor = Role::create(['name' => 'editor']);
    $user->roles()->sync([$admin->id, $editor->id]);

    return 'seeded';
});

Route::get('/rel/users', fn() => User::with('posts', 'roles')->get());      // eager: 3 upita ukupno

Route::get('/rel/lazy', fn() => User::first()->posts);                      // lazy: upit pri pristupu

Route::get('/rel/posts', fn() => Post::with('user')->get());                // belongsTo

Route::get('/rel/roles/{role}', fn(Role $role) => $role->load('users'));    // binding + belongsToMany
