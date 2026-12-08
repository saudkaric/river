<?php

return [
    'name'  => env('APP_NAME', 'River'),
    'env'   => env('APP_ENV', 'production'),
    'debug' => env('APP_DEBUG', false),
    'url'   => env('APP_URL', 'http://localhost'),

    // proxyji kojima vjerujemo za X-Forwarded-For/-Proto: IP adrese i CIDR rasponi odvojeni zarezom
    // (npr. 10.0.0.0/8,172.16.0.0/12). Prazno = nikome. "*" samo ako je app dostupna isključivo preko proxyja.
    'trusted_proxies' => env('TRUSTED_PROXIES', ''),

    'providers' => [
        App\Providers\AppServiceProvider::class,
        App\Providers\RouteServiceProvider::class,
    ],
];
