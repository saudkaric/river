<?php

declare(strict_types=1);

namespace River\Core\Queue;

use Throwable;

/** Job koji u redu nosi poziv listenera (ShouldQueue): klasa, metoda i argumenti (događaj). */
class CallQueuedListener extends Job
{
    public function __construct(
        public string $class,
        public string $method,
        public array $data = [],
    ) {}

    public static function for(object $listener, string $method, array $data): static
    {
        $job = new static($listener::class, $method, $data);

        // javna svojstva listenera: $queue, $connection, $delay, $tries, $backoff
        foreach (get_object_vars($listener) as $name => $value) {
            if (in_array($name, ['queue', 'connection', 'delay', 'tries', 'backoff'], true) && $value !== null) {
                $job->$name = $value;
            }
        }

        return $job;
    }

    public function handle(): void
    {
        $listener = app()->make($this->class);

        $listener->{$this->method}(...$this->data);
    }

    public function failed(Throwable $e): void
    {
        $listener = app()->make($this->class);

        if (method_exists($listener, 'failed')) {
            $listener->failed(...$this->data, ...[$e]);
        }
    }
}
