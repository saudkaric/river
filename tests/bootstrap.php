<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use River\Core\Application;
use River\Core\Database\Migrations\Migrator;
use River\Core\Database\Schema\Schema;

$app = new Application(dirname(__DIR__));

$name = (string) config('database.default');
$database = (string) config("database.connections.$name.database");

if (!str_ends_with($database, '_test')) {
    fwrite(STDERR, "Refusing to run tests against [$database]. The test database name must end with _test (see phpunit.xml).\n");
    exit(1);
}

// svako pokretanje: čista šema (migracije se ne mogu u transakciji, pa ih radimo jednom ovdje)
Schema::dropAllTables();
$app->make(Migrator::class)->run();

restore_error_handler();
