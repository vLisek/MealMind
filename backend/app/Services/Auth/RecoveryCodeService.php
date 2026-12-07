<?php

namespace App\Services\Auth;

use App\Models\TwoFactorRecoveryCode;
use App\Models\User;
use LogicException;
use ParagonIE\ConstantTime\Base32;

/**
 * Single-use recovery codes (#26).
 *
 * A code is 16 random bytes encoded as 26 Base32 characters (A-Z, 2-7,
 * no padding). It is shown to the user in hyphen-separated groups; input
 * is normalized by removing hyphens and spaces and upper-casing ASCII
 * letters. Only SHA-256 of the normalized value is stored.
 *
 * All methods must be called inside a transaction that already holds
 * the lock on the user's row.
 */
class RecoveryCodeService
{
    private const LENGTH = 26;

    private readonly int $count;

    private readonly int $bytes;

    public function __construct()
    {
        $count = config('security.two_factor.recovery_codes_count');
        $bytes = config('security.two_factor.recovery_code_bytes');

        if ($count !== 10 || $bytes !== 16) {
            throw new LogicException(
                'Invalid recovery code configuration.'
            );
        }

        $this->count = $count;
        $this->bytes = $bytes;
    }

    /**
     * Replace all recovery codes of the user with a new set.
     *
     * @return list<string> formatted codes, returned to the user once
     */
    public function replace(User $user): array
    {
        TwoFactorRecoveryCode::query()
            ->where('user_id', $user->id)
            ->delete();

        $now = now('UTC')->toImmutable()->startOfSecond();
        $codes = [];
        $hashes = [];

        while (count($codes) < $this->count) {
            $code = Base32::encodeUpperUnpadded(
                random_bytes($this->bytes)
            );

            $hash = $this->hash($code);

            if (isset($hashes[$hash])) {
                continue;
            }

            $hashes[$hash] = true;
            $codes[] = $this->format($code);
        }

        foreach (array_keys($hashes) as $hash) {
            $row = new TwoFactorRecoveryCode;

            $row->forceFill([
                'user_id' => $user->id,
                'code_hash' => $hash,
                'created_at' => $now,
            ])->save();
        }

        return $codes;
    }

    /**
     * Mark a matching unused code as used. Returns false for an unknown,
     * already used or malformed code. Rolling back the surrounding
     * transaction restores the code.
     */
    public function consume(
        User $user,
        #[\SensitiveParameter] string $input
    ): bool {
        $normalized = $this->normalize($input);

        if ($normalized === null) {
            return false;
        }

        $affected = TwoFactorRecoveryCode::query()
            ->where('user_id', $user->id)
            ->where('code_hash', $this->hash($normalized))
            ->whereNull('used_at')
            ->update([
                'used_at' => now('UTC')->toImmutable()->startOfSecond(),
            ]);

        return $affected === 1;
    }

    public function normalize(
        #[\SensitiveParameter] string $input
    ): ?string {
        $normalized = strtoupper(
            str_replace(['-', ' '], '', $input)
        );

        return preg_match('/^[A-Z2-7]{26}$/D', $normalized) === 1
            ? $normalized
            : null;
    }

    public function hash(
        #[\SensitiveParameter] string $normalized
    ): string {
        return hash('sha256', $normalized);
    }

    private function format(
        #[\SensitiveParameter] string $code
    ): string {
        // 26 characters: 5-5-5-5-6.
        return implode('-', [
            substr($code, 0, 5),
            substr($code, 5, 5),
            substr($code, 10, 5),
            substr($code, 15, 5),
            substr($code, 20, self::LENGTH - 20),
        ]);
    }
}
