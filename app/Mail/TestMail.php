<?php

declare(strict_types=1);

namespace App\Mail;

use River\Core\Mail\Mailable;

class TestMail extends Mailable
{
    public function build(): static
    {
        return $this->subject('Subject')
            ->view('emails.example');
    }
}
