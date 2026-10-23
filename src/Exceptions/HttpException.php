<?php

declare(strict_types=1);

namespace River\Core\Exceptions;

use RuntimeException;
use Throwable;

class HttpException extends RuntimeException
{
    public function __construct(
        private int $status,
        string $message = '',
        private array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function status(): int  { return $this->status; }
    public function headers(): array { return $this->headers; }
}
