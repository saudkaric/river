<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\User;
use River\Core\Mail\Mailable;

class ResetPasswordMail extends Mailable
{
    public function __construct(private User $user, private string $url) {}

    public function build(): static
    {
        return $this->subject('Reset your password')
            ->view('emails.reset-password', [
                'user'    => $this->user,
                'url'     => $this->url,
                'minutes' => config('auth.reset_expire', 60),
            ]);
    }
}
