<?php

return [
    'host'       => env('MAIL_HOST', 'lerd-mailpit'),
    'port'       => (int) env('MAIL_PORT', 1025),
    'username'   => env('MAIL_USERNAME'),
    'password'   => env('MAIL_PASSWORD'),
    'encryption' => env('MAIL_ENCRYPTION'),   // null, 'tls' ili 'ssl'

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@river.test'),
        'name'    => env('MAIL_FROM_NAME', env('APP_NAME', 'River')),
    ],
];
