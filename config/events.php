<?php

return [
    // Događaj => listeneri (klasa sa handle() metodom, 'Klasa@metoda' ili [Klasa::class, 'metoda'])
    'listen' => [
        App\Events\UserRegistered::class => [
            App\Listeners\SendWelcomeEmail::class,
        ],
    ],

    // Model => observer klasa (metode se zovu kao model eventi: creating, created, updating, ...)
    'observers' => [
        // App\Models\User::class => App\Observers\UserObserver::class,
    ],
];
