<?php

namespace App\Exceptions\Auth;

use RuntimeException;

class InvalidAccessToken extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode = 'invalid_token',
    ) {
        parent::__construct(
            $errorCode === 'token_expired'
                ? 'The access token has expired.'
                : 'The access token is invalid.'
        );
    }
}
