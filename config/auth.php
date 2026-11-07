<?php

return [
    'model'        => App\Models\User::class,
    'reset_expire' => 60,           // minute
    'token_expire' => 60 * 24 * 30, // minute, null = token ne ističe
];
