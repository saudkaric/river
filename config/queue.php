<?php

return [
    // sync = izvršava odmah u requestu (razvoj, testovi); database = red u tabeli `jobs` + `php craft queue:work`
    'default' => env('QUEUE_CONNECTION', 'sync'),

    'connections' => [
        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver'      => 'database',
            'table'       => 'jobs',
            'queue'       => 'default',
            'retry_after' => 90,   // sekundi; mora biti veće od najdužeg joba
        ],
    ],

    'failed' => [
        'table' => 'failed_jobs',
    ],
];
