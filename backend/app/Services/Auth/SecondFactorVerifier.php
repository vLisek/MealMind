<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserTwoFactor;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Verifies and consumes a TOTP code or a recovery code (#26).
 *
 * Shared by login verification, TOTP deactivation and recovery code
 * regeneration, so replay protection (`last_used_step`) is common for
 * every operation that uses the same secret. Must run inside a
 * transaction holding the lock on the user and on its user_two_factors
 * row; consumption is rolled back together with that transaction.
 */
class SecondFactorVerifier
{
    public function __construct(
        private readonly TotpService $totpService,
        private readonly RecoveryCodeService $recoveryCodeService,
    ) {}

    public function verifyAndConsume(
        User $user,
        UserTwoFactor $twoFactor,
        #[\SensitiveParameter] ?string $code,
        #[\SensitiveParameter] ?string $recoveryCode
    ): bool {
        if (($code === null) === ($recoveryCode === null)) {
            throw new InvalidArgumentException(
                'Exactly one of code or recovery code is required.'
            );
        }

        if ($code !== null) {
            return $this->consumeTotp($twoFactor, $code);
        }

        return $this->recoveryCodeService->consume(
            $user,
            $recoveryCode
        );
    }

    /**
     * Match the code and atomically record its time step as used.
     */
    public function consumeTotp(
        UserTwoFactor $twoFactor,
        #[\SensitiveParameter] string $code
    ): bool {
        try {
            $secret = $twoFactor->secret;
        } catch (DecryptException) {
            // APP_KEY lost or rotated without APP_PREVIOUS_KEYS. The code
            // cannot be checked, so it counts as a failed attempt and the
            // user can still sign in with a recovery code. Only the user id
            // is logged, never the stored value.
            Log::warning('TOTP secret could not be decrypted.', [
                'user_id' => $twoFactor->user_id,
            ]);

            return false;
        }

        $step = $this->totpService->matchStep(
            $secret,
            $code,
            $twoFactor->last_used_step
        );

        if ($step === null) {
            return false;
        }

        $affected = UserTwoFactor::query()
            ->whereKey($twoFactor->user_id)
            ->where(function ($query) use ($step) {
                $query->whereNull('last_used_step')
                    ->orWhere('last_used_step', '<', $step);
            })
            ->update([
                'last_used_step' => $step,
                'updated_at' => now('UTC')->toImmutable()->startOfSecond(),
            ]);

        if ($affected !== 1) {
            return false;
        }

        $twoFactor->setRawAttributes(
            array_merge($twoFactor->getAttributes(), [
                'last_used_step' => $step,
            ]),
            true
        );

        return true;
    }
}
