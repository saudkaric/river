<?php

/** Tačke odvajaj zarezom u .env: CORS_ALLOWED_ORIGINS=https://app.example.com,https://*.example.org */
$list = static fn(string $key, string $default): array =>
    array_values(array_filter(array_map('trim', explode(',', (string) env($key, $default)))));

return [
    // Putanje (bez početne kose crte) na koje se CORS odnosi. Podržan je * (fnmatch).
    'paths' => ['api', 'api/*'],

    // '*' = svi; ili tačni origini; ili obrazac sa * (npr. https://*.example.com)
    'allowed_origins' => $list('CORS_ALLOWED_ORIGINS', '*'),

    'allowed_methods' => $list('CORS_ALLOWED_METHODS', 'GET,POST,PUT,PATCH,DELETE,OPTIONS'),

    // '*' = vrati ono što je browser tražio u Access-Control-Request-Headers
    'allowed_headers' => $list('CORS_ALLOWED_HEADERS', '*'),

    // headeri koje JavaScript na drugom domenu smije čitati iz odgovora
    'exposed_headers' => ['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'Retry-After'],

    // koliko sekundi browser smije keširati preflight
    'max_age' => (int) env('CORS_MAX_AGE', 600),

    // cookies / Authorization header sa drugog domena; tada se '*' ne šalje nego tačan origin
    'supports_credentials' => filter_var(env('CORS_SUPPORTS_CREDENTIALS', false), FILTER_VALIDATE_BOOLEAN),
];
