<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Middleware\TimerMiddleware;
use River\Core\Application;
use River\Core\Http\Request;
use River\Core\Middleware\StartSession;
use River\Core\Middleware\VerifyCsrfToken;
use River\Core\Routing\Route;

$app = new Application(dirname(__DIR__));

$app->middleware(TimerMiddleware::class)
    ->middleware(StartSession::class)       // mora ići prije CSRF-a
    ->middleware(VerifyCsrfToken::class);

Route::setRouter($app->router());
require __DIR__ . '/../routes/web.php';

$app->handle(Request::capture())->send();
