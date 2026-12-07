<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidCredentials;
use App\Exceptions\Auth\InvalidTwoFactorCode;
use App\Exceptions\Auth\TwoFactorStateConflict;
use App\Models\AuthSession;
use App\Models\User;
use App\Models\UserTwoFactor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Setup, activation, deactivation and recovery code regeneration (#26).
 *
 * Passing AuthenticateJwt is not enough: every operation locks the
 * user first and then re-checks, under that lock, that the session is
 * still active and matches the current auth_version, and - for
 * operations confirmed with the current password - that the password
 * hash has not changed since it was verified. A request started before
 * a password reset therefore cannot modify the TOTP configuration
 * after the reset has committed.
 */
class TwoFactorManagementService
{
    private readonly int $setupTtl;

    public function __construct(
        private readonly PasswordService $passwordService,
        private readonly TotpService $totpService,
        private readonly RecoveryCodeService $recoveryCodeService,
        private readonly SecondFactorVerifier $verifier,
        private readonly CredentialInvalidationService $credentialInvalidationService,
    ) {
        $ttl = config('security.two_factor.setup_ttl_seconds');

        if (! is_int($ttl) || $ttl < 60 || $ttl > 600) {
            throw new LogicException(
                'Invalid two-factor setup configuration.'
            );
        }

        $this->setupTtl = $ttl;
    }

    /**
     * Start (or restart) a pending setup with a new secret.
     *
     * @return array{secret: string, otpauth_uri: string, expires_at: CarbonImmutable}
     */
    public function setup(
        User $user,
        AuthSession $session,
        #[\SensitiveParameter] string $currentPassword
    ): array {
        $passwordHash = $this->verifyPassword($user, $currentPassword);

        return DB::transaction(function () use ($user, $session, $passwordHash) {
            [$locked, $twoFactor] = $this->lockContext(
                $user,
                $session,
                $passwordHash
            );

            if ($twoFactor?->isConfirmed()) {
                throw new TwoFactorStateConflict('two_factor_already_enabled');
            }

            $now = now('UTC')->toImmutable()->startOfSecond();
            $secret = $this->totpService->generateSecret();
            $expiresAt = $now->addSeconds($this->setupTtl);

            $twoFactor ??= new UserTwoFactor;

            $twoFactor->forceFill([
                'user_id' => $locked->id,
                'secret' => $secret,
                'setup_expires_at' => $expiresAt,
                'confirmed_at' => null,
                'last_used_step' => null,
            ])->save();

            return [
                'secret' => $secret,
                'otpauth_uri' => $this->totpService->provisioningUri(
                    $secret,
                    $locked->email
                ),
                'expires_at' => $expiresAt,
            ];
        });
    }

    /**
     * Activate TOTP with a code from the pending setup.
     *
     * Increments auth_version and revokes every session, including the
     * current one. The code's time step is recorded, so the same code
     * cannot be used again for the following login.
     *
     * @return list<string> recovery codes, shown once
     */
    public function confirm(
        User $user,
        AuthSession $session,
        #[\SensitiveParameter] string $code
    ): array {
        return DB::transaction(function () use ($user, $session, $code) {
            [$locked, $twoFactor] = $this->lockContext($user, $session);

            if ($twoFactor?->isConfirmed()) {
                throw new TwoFactorStateConflict('two_factor_already_enabled');
            }

            if ($twoFactor === null || $twoFactor->isPendingSetupExpired()) {
                throw new TwoFactorStateConflict('two_factor_setup_expired');
            }

            if (! $this->verifier->consumeTotp($twoFactor, $code)) {
                throw new InvalidTwoFactorCode;
            }

            $twoFactor->forceFill([
                'confirmed_at' => now('UTC')->toImmutable()->startOfSecond(),
                'setup_expires_at' => null,
            ])->save();

            $codes = $this->recoveryCodeService->replace($locked);

            $this->credentialInvalidationService->invalidateAll(
                $locked->id,
                'two_factor_enabled'
            );

            return $codes;
        });
    }

    /**
     * Deactivate TOTP. Removes the secret and all recovery codes,
     * increments auth_version and revokes every session.
     */
    public function disable(
        User $user,
        AuthSession $session,
        #[\SensitiveParameter] string $currentPassword,
        #[\SensitiveParameter] ?string $code,
        #[\SensitiveParameter] ?string $recoveryCode
    ): void {
        $passwordHash = $this->verifyPassword($user, $currentPassword);

        DB::transaction(function () use (
            $user,
            $session,
            $passwordHash,
            $code,
            $recoveryCode
        ) {
            [$locked, $twoFactor] = $this->lockEnabledContext(
                $user,
                $session,
                $passwordHash,
                $code,
                $recoveryCode
            );

            $locked->recoveryCodes()->delete();
            $twoFactor->delete();

            $this->credentialInvalidationService->invalidateAll(
                $locked->id,
                'two_factor_disabled'
            );
        });
    }

    /**
     * Replace the recovery codes. Does not change auth_version and does
     * not revoke sessions.
     *
     * @return list<string> recovery codes, shown once
     */
    public function regenerateRecoveryCodes(
        User $user,
        AuthSession $session,
        #[\SensitiveParameter] string $currentPassword,
        #[\SensitiveParameter] ?string $code,
        #[\SensitiveParameter] ?string $recoveryCode
    ): array {
        $passwordHash = $this->verifyPassword($user, $currentPassword);

        return DB::transaction(function () use (
            $user,
            $session,
            $passwordHash,
            $code,
            $recoveryCode
        ) {
            [$locked] = $this->lockEnabledContext(
                $user,
                $session,
                $passwordHash,
                $code,
                $recoveryCode
            );

            return $this->recoveryCodeService->replace($locked);
        });
    }

    /**
     * Verify the current password outside the transaction (Argon2id is
     * slow) and return the hash it was checked against.
     */
    private function verifyPassword(
        User $user,
        #[\SensitiveParameter] string $password
    ): string {
        $hash = $user->getAuthPassword();

        if (! $this->passwordService->verify($password, $hash)) {
            throw new InvalidCredentials;
        }

        return $hash;
    }

    /**
     * @return array{User, UserTwoFactor}
     */
    private function lockEnabledContext(
        User $user,
        AuthSession $session,
        string $passwordHash,
        #[\SensitiveParameter] ?string $code,
        #[\SensitiveParameter] ?string $recoveryCode
    ): array {
        [$locked, $twoFactor] = $this->lockContext(
            $user,
            $session,
            $passwordHash
        );

        if ($twoFactor === null || ! $twoFactor->isConfirmed()) {
            throw new TwoFactorStateConflict('two_factor_not_enabled');
        }

        if (! $this->verifier->verifyAndConsume(
            $locked,
            $twoFactor,
            $code,
            $recoveryCode
        )) {
            throw new InvalidTwoFactorCode;
        }

        return [$locked, $twoFactor];
    }

    /**
     * Lock users -> user_two_factors -> auth_sessions and re-validate
     * the authentication context under the user's lock.
     *
     * @return array{User, ?UserTwoFactor}
     */
    private function lockContext(
        User $user,
        AuthSession $session,
        ?string $passwordHash = null
    ): array {
        $locked = User::query()
            ->whereKey($user->getKey())
            ->lockForUpdate()
            ->first();

        if ($locked === null) {
            throw new InvalidAuthSession;
        }

        $twoFactor = UserTwoFactor::query()
            ->whereKey($locked->id)
            ->lockForUpdate()
            ->first();

        $current = AuthSession::query()
            ->whereKey($session->getKey())
            ->where('user_id', $locked->id)
            ->sharedLock()
            ->first();

        if (
            $current === null
            || $current->isRevoked()
            || $current->auth_version !== $locked->auth_version
        ) {
            throw new InvalidAuthSession;
        }

        if ($current->isExpired()) {
            throw new InvalidAuthSession('session_expired');
        }

        if (
            $passwordHash !== null
            && ! hash_equals($locked->getAuthPassword(), $passwordHash)
        ) {
            throw new InvalidAuthSession;
        }

        return [$locked, $twoFactor];
    }
}
