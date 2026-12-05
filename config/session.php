<?php

return [
    // 'file' (PHP sesije na disku) ili 'array' (u memoriji, za testove)
    'driver'   => env('SESSION_DRIVER', 'file'),

    'path'     => 'storage/sessions',

    // sekunde (SESSION_LIFETIME je u minutama)
    'lifetime' => (int) env('SESSION_LIFETIME', 120) * 60,

    // null = automatski prema APP_URL (https => secure cookie)
    'secure'   => env('SESSION_SECURE'),
];
