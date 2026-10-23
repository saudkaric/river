<?php

declare(strict_types=1);

namespace River\Core\Validation;

use RuntimeException;

class ValidationException extends RuntimeException
{
    public function __construct(private array $errors)
    {
        parent::__construct('The given data was invalid.');
    }

    /** @return array<string, string[]> */
    public function errors(): array
    {
        return $this->errors;
    }
}
