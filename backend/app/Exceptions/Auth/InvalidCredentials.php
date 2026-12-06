<?php

namespace App\Exceptions\Auth;

use RuntimeException;

class InvalidCredentials extends RuntimeException
{
    public readonly string $errorCode;

    public function __construct()
    {
        $this->errorCode = 'invalid_credentials';

        parent::__construct(
            'The provided credentials are invalid.'
        );
    }
}
