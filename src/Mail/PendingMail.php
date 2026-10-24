<?php

declare(strict_types=1);

namespace River\Core\Mail;

class PendingMail
{
    /** @var array<int, array{0: string, 1: ?string}> */
    private array $to = [];

    public function __construct(private Mailer $mailer) {}

    /** to('a@x.com'), to('a@x.com', 'Ime') ili to(['a@x.com', 'b@x.com']) */
    public function to(string|array $address, ?string $name = null): static
    {
        foreach ((array) $address as $item) {
            $this->to[] = [(string) $item, is_string($address) ? $name : null];
        }

        return $this;
    }

    public function send(Mailable $mailable): void
    {
        $this->mailer->send($this->to, $mailable);
    }
}
