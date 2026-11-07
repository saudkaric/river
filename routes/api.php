<?php

use App\Controllers\Api\AuthController;
use App\Controllers\Api\UserController;
use App\Middleware\AuthenticateToken;
use River\Core\Middleware\ThrottleRequests;
use River\Core\Routing\Route;

Route::get('/ping', fn() => ['status' => 'ok', 'time' => date('c')])->name('ping');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware(ThrottleRequests::with(10, 1, 'api-login'))
    ->name('login');

// iza tokena: AuthenticateToken mora ići prije throttlea, da brojač bude po korisniku
Route::group([
    'middleware' => [AuthenticateToken::class, ThrottleRequests::with(60, 1, 'api-user')],
], function () {
    Route::get('/me', [AuthController::class, 'me'])->name('me');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::resource('users', UserController::class, ['except' => ['create', 'edit']]);
});
