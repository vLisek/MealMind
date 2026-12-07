<?php

namespace App\Exceptions\Auth;

use RuntimeException;

/**
 * The requested TOTP operation does not match the current TOTP state
 * of the user (HTTP 409).
 */
class TwoFactorStateConflict extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
    ) {
        parent::__construct(match ($errorCode) {
            'two_factor_already_enabled' => 'Two-factor authentication is already enabled.',
            'two_factor_not_enabled' => 'Two-factor authentication is not enabled.',
            'two_factor_setup_expired' => 'There is no active two-factor setup or it has expired.',
        });
    }
}
