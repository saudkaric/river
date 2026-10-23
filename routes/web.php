<?php

use River\Core\Routing\Route;
use App\Controllers\HomeController;

use App\Controllers\AuthController;
use App\Middleware\Authenticate;
use App\Middleware\RedirectIfAuthenticated;

Route::get('/login', [AuthController::class, 'showLogin'])->middleware(RedirectIfAuthenticated::class);
Route::post('/login', [AuthController::class, 'login'])->middleware(RedirectIfAuthenticated::class);

Route::get('/register', [AuthController::class, 'showRegister'])->middleware(RedirectIfAuthenticated::class);
Route::post('/register', [AuthController::class, 'register'])->middleware(RedirectIfAuthenticated::class);

Route::post('/logout', [AuthController::class, 'logout'])->middleware(Authenticate::class);

Route::get('/dashboard', fn() => view('dashboard'))->middleware(Authenticate::class);

Route::get('/', [HomeController::class, 'index']);
Route::get('/about', [HomeController::class, 'about']);
