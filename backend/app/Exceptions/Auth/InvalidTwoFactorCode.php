<?php

namespace App\Exceptions\Auth;

use RuntimeException;

class InvalidTwoFactorCode extends RuntimeException
{
    public readonly string $errorCode;

    public function __construct()
    {
        $this->errorCode = 'invalid_two_factor_code';

        parent::__construct(
            'The provided two-factor code is invalid.'
        );
    }
}
