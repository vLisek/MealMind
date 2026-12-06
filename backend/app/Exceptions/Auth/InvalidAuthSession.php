<?php

namespace App\Exceptions\Auth;

use RuntimeException;

class InvalidAuthSession extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode = 'session_revoked',
    ) {
        parent::__construct(match ($errorCode) {
            'session_expired' => 'The authentication session has expired.',
            'session_revoked' => 'The authentication session is no longer active.',
            default => 'The authentication session is invalid.',
        });
    }
}
