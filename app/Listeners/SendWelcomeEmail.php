<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\UserRegistered;
use App\Mail\WelcomeMail;
use River\Core\Mail\Mail;
use Throwable;

class SendWelcomeEmail
{
    public function handle(UserRegistered $event): void
    {
        $user = $event->user;

        // neuspjelo slanje maila ne smije srušiti registraciju
        try {
            Mail::to($user->email, $user->name)->send(new WelcomeMail($user));
        } catch (Throwable $e) {
            logger()->error('Welcome mail failed', ['user_id' => $user->id, 'exception' => $e]);
        }
    }
}
