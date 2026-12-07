<?php

namespace App\Exceptions\Auth;

use RuntimeException;

class InvalidResetToken extends RuntimeException
{
    public readonly string $errorCode;

    public function __construct()
    {
        $this->errorCode = 'invalid_reset_token';

        parent::__construct(
            'The password reset token is invalid or has expired.'
        );
    }
}
