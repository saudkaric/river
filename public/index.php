<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use River\Core\Application;
use River\Core\Http\Request;

$app = new Application(dirname(__DIR__));

$app->handle(Request::capture())->send();
