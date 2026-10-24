<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\User;
use River\Core\Mail\Mailable;

class WelcomeMail extends Mailable
{
    public function __construct(private User $user) {}

    public function build(): static
    {
        return $this->subject('Welcome to ' . config('app.name'))
            ->view('emails.welcome', ['user' => $this->user]);
    }
}
