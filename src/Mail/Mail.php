<?php

declare(strict_types=1);

namespace River\Core\Mail;

class Mail
{
    public static function to(string|array $address, ?string $name = null): PendingMail
    {
        return (new PendingMail(app(Mailer::class)))->to($address, $name);
    }
}
