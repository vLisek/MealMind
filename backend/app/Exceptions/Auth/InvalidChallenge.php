<?php

namespace App\Exceptions\Auth;

use RuntimeException;

/**
 * The second-step login challenge cannot be used (#26).
 *
 * `challenge_expired` is reserved for a challenge that is otherwise
 * still valid; every other failure is `invalid_challenge`.
 */
class InvalidChallenge extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode = 'invalid_challenge',
    ) {
        parent::__construct(
            $errorCode === 'challenge_expired'
                ? 'The two-factor challenge has expired.'
                : 'The two-factor challenge is invalid.'
        );
    }
}
