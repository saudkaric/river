<?php

declare(strict_types=1);

namespace River\Core\Testing;

use PHPUnit\Framework\Assert;
use River\Core\Mail\Mailable;
use River\Core\Mail\Mailer;

/** Ne šalje ništa, samo pamti poruke. U testu: $mail = $this->fakeMail(); */
class FakeMailer extends Mailer
{
    /** @var array<int, array{to: array<int, array{0: string, 1: ?string}>, mailable: Mailable}> */
    public array $sent = [];

    /** Ako je postavljeno, send() baca ovaj izuzetak (simulacija pale SMTP veze). */
    public ?\Throwable $failWith = null;

    public function send(array $to, Mailable $mailable): void
    {
        if ($this->failWith !== null) {
            throw $this->failWith;
        }

        $mailable->build();

        $this->sent[] = ['to' => $to, 'mailable' => $mailable];
    }

    /** @return Mailable[] */
    public function sentOf(string $class): array
    {
        $found = [];

        foreach ($this->sent as $message) {
            if ($message['mailable'] instanceof $class) {
                $found[] = $message['mailable'];
            }
        }

        return $found;
    }

    public function assertSent(string $class, ?string $to = null): Mailable
    {
        foreach ($this->sent as $message) {
            if (!$message['mailable'] instanceof $class) {
                continue;
            }

            if ($to === null || in_array($to, array_column($message['to'], 0), true)) {
                return $message['mailable'];
            }
        }

        Assert::fail("Expected [$class] to be sent" . ($to !== null ? " to [$to]" : '') . '.');
    }

    public function assertSentCount(int $count): static
    {
        Assert::assertCount($count, $this->sent);

        return $this;
    }

    public function assertNothingSent(): static
    {
        Assert::assertSame([], $this->sent, 'Expected no mail to be sent.');

        return $this;
    }
}
