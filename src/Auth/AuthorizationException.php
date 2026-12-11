<?php

declare(strict_types=1);

namespace River\Core\Auth;

use River\Core\Exceptions\HttpException;

/** Baca je Gate::authorize(); Handler je pretvara u 403 (HttpException). */
class AuthorizationException extends HttpException
{
    public function __construct(string $message = 'This action is unauthorized.')
    {
        parent::__construct(403, $message);
    }
}
