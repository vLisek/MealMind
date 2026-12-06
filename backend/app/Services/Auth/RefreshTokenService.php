<?php

namespace App\Services\Auth;

use InvalidArgumentException;
use LogicException;

class RefreshTokenService
{
    private readonly int $bytes;

    private readonly string $hashAlgorithm;

    public function __construct()
    {
        $bytes = config('security.refresh_token.bytes');
        $algorithm = config('security.refresh_token.hash_algorithm');

        if ($bytes !== 32 || $algorithm !== 'sha256') {
            throw new LogicException(
                'Invalid refresh token configuration.'
            );
        }

        $this->bytes = $bytes;
        $this->hashAlgorithm = $algorithm;
    }

    public function generate(): string
    {
        return $this->encode(random_bytes($this->bytes));
    }

    public function hash(
        #[\SensitiveParameter] string $token
    ): string {
        if (! $this->isValidFormat($token)) {
            throw new InvalidArgumentException(
                'Invalid refresh token format.'
            );
        }

        return hash($this->hashAlgorithm, $token);
    }

    public function isValidFormat(
        #[\SensitiveParameter] string $token
    ): bool {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) !== 1) {
            return false;
        }

        $decoded = base64_decode(
            strtr($token, '-_', '+/').'=',
            true
        );

        return $decoded !== false
            && strlen($decoded) === $this->bytes
            && $this->encode($decoded) === $token;
    }

    private function encode(
        #[\SensitiveParameter] string $bytes
    ): string {
        return rtrim(
            strtr(base64_encode($bytes), '+/', '-_'),
            '='
        );
    }
}
