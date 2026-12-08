<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\UserRegistered;
use App\Mail\WelcomeMail;
use River\Core\Mail\Mail;
use River\Core\Queue\ShouldQueue;
use Throwable;

/**
 * Ide u red (QUEUE_CONNECTION=database): registracija ne čeka SMTP, a neuspjelo slanje
 * se ponavlja nakon 10s i 60s. Sa sync driverom (default) izvršava se odmah.
 */
class SendWelcomeEmail implements ShouldQueue
{
    public int $tries = 3;
    public array $backoff = [10, 60];

    public function handle(UserRegistered $event): void
    {
        $user = $event->user;

        Mail::to($user->email, $user->name)->send(new WelcomeMail($user));
    }

    public function failed(UserRegistered $event, Throwable $e): void
    {
        logger()->error('Welcome mail failed', ['user_id' => $event->user->id, 'exception' => $e->getMessage()]);
    }
}
