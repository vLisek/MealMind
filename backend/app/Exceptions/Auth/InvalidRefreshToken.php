<?php

namespace App\Exceptions\Auth;

use RuntimeException;

class InvalidRefreshToken extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode = 'invalid_refresh_token',
    ) {
        parent::__construct(match ($errorCode) {
            'refresh_token_reused' => 'The refresh token has already been used.',
            'session_expired' => 'The authentication session has expired.',
            'session_revoked' => 'The authentication session is no longer active.',
            default => 'The refresh token is invalid.',
        });
    }
}
