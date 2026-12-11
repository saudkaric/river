<?php

return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [
        // privatno: dostupno samo kroz aplikaciju (kontroler provjeri ko smije)
        'local' => [
            'driver' => 'local',
            'root'   => 'storage/app',
        ],

        // javno: php craft storage:link pravi public/storage => storage/app/public
        'public' => [
            'driver' => 'local',
            'root'   => 'storage/app/public',
            'url'    => '/storage',
        ],
    ],
];
