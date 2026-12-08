<?php

declare(strict_types=1);

namespace River\Core\Queue;

use Throwable;

/**
 * class SendInvoice extends Job
 * {
 *     public int $tries = 5;
 *     public array $backoff = [10, 60, 300];
 *
 *     public function __construct(private Invoice $invoice) {}
 *     public function handle(Mailer $mailer): void { ... }   // parametri se auto-wire-uju
 * }
 *
 * handle() nije deklarisan ovdje da bi mogao tražiti zavisnosti (container ih ubacuje).
 *
 * SendInvoice::dispatch($invoice);
 * dispatch((new SendInvoice($invoice))->onQueue('mail')->delay(60));
 *
 * @method void handle()
 */
abstract class Job
{
    use SerializesModels;

    /** Najviše pokušaja (0 = neograničeno). */
    public int $tries = 3;

    /** Sekundi čekanja prije sljedećeg pokušaja; niz = po pokušaju (zadnja vrijednost važi dalje). */
    public int|array $backoff = 0;

    public ?string $queue = null;
    public ?string $connection = null;
    public int $delay = 0;

    private int $attempts = 0;

    /** Poziva se kad su svi pokušaji iskorišteni. */
    public function failed(Throwable $e): void {}

    public static function dispatch(mixed ...$args): mixed
    {
        return dispatch(new static(...$args));
    }

    public function onQueue(string $queue): static
    {
        $this->queue = $queue;

        return $this;
    }

    public function onConnection(string $connection): static
    {
        $this->connection = $connection;

        return $this;
    }

    public function delay(int $seconds): static
    {
        $this->delay = $seconds;

        return $this;
    }

    /** Koji je ovo pokušaj (1 = prvi). */
    public function attempts(): int
    {
        return $this->attempts;
    }

    public function setAttempts(int $attempts): static
    {
        $this->attempts = $attempts;

        return $this;
    }
}
