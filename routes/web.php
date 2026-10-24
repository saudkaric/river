<?php

use River\Core\Routing\Route;
use App\Controllers\AuthController;
use App\Controllers\UserController;
use App\Middleware\Authenticate;
use App\Middleware\RedirectIfAuthenticated;
use App\Controllers\PasswordResetController;
use River\Core\Middleware\ThrottleRequests;

Route::get('/forgot-password', [PasswordResetController::class, 'showForgot'])
    ->middleware(RedirectIfAuthenticated::class)->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
        ->middleware([RedirectIfAuthenticated::class, ThrottleRequests::with(5, 1)])
        ->name('password.email');

Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])
    ->middleware(RedirectIfAuthenticated::class)->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])
    ->middleware(RedirectIfAuthenticated::class)->name('password.update');

Route::get('/login', [AuthController::class, 'showLogin'])
    ->middleware(RedirectIfAuthenticated::class)->name('login');
Route::post('/login', [AuthController::class, 'login'])
    ->middleware([RedirectIfAuthenticated::class, ThrottleRequests::with(20, 1)]);

Route::get('/register', [AuthController::class, 'showRegister'])
    ->middleware(RedirectIfAuthenticated::class)->name('register');
Route::post('/register', [AuthController::class, 'register'])
    ->middleware([RedirectIfAuthenticated::class, ThrottleRequests::with(10, 1)]);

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


use River\Core\Cache\Cache;
Route::get('/cache/test', fn() => [
    'visits' => Cache::increment('visits', 1, 30),
    'cached' => Cache::remember('time', 10, fn() => date('H:i:s')),
    'ttl'    => Cache::ttl('visits'),
    'now'    => date('H:i:s'),
]);

Route::get('/throttle/test', fn() => 'ok')->middleware(ThrottleRequests::with(3, 1));
