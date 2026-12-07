<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidCredentials;
use App\Models\AuthSession;
use App\Models\User;
use App\Models\UserTwoFactor;
use Illuminate\Support\Facades\DB;

class LoginService
{
    public function __construct(
        private readonly PasswordService $passwordService,
        private readonly AuthSessionService $authSessionService,
        private readonly TwoFactorChallengeService $challengeService,
    ) {}

    /**
     * Without TOTP the result holds a full session; with confirmed TOTP
     * it holds only a second-step challenge (#26).
     *
     * @return array{
     *     two_factor_required: false,
     *     user: User,
     *     session: AuthSession,
     *     access_token: string,
     *     expires_in: int,
     *     refresh_token: string
     * }|array{
     *     two_factor_required: true,
     *     challenge_token: string,
     *     expires_in: int
     * }
     */
    public function login(
        string $email,
        #[\SensitiveParameter] string $password
    ): array {
        $verifiedUser = $this->verifyCredentials(
            $email,
            $password
        );

        // Re-checking the verified credentials, reading the TOTP state and
        // deciding between a challenge and a full session happen under one
        // lock of the user. TOTP activation locks the same row first, so a
        // login can never observe "TOTP disabled" and then issue a session
        // after a concurrent activation has committed.
        return DB::transaction(function () use ($verifiedUser) {
            $user = User::query()
                ->whereKey($verifiedUser->getKey())
                ->lockForUpdate()
                ->first();

            if (
                $user === null
                || $user->auth_version !== $verifiedUser->auth_version
                || ! hash_equals(
                    $user->getAuthPassword(),
                    $verifiedUser->getAuthPassword()
                )
            ) {
                throw new InvalidCredentials;
            }

            $twoFactorEnabled = UserTwoFactor::query()
                ->whereKey($user->id)
                ->whereNotNull('confirmed_at')
                ->exists();

            if ($twoFactorEnabled) {
                return [
                    'two_factor_required' => true,
                    ...$this->challengeService->issue($user),
                ];
            }

            try {
                $issued = $this->authSessionService->create($user);
            } catch (InvalidAuthSession) {
                throw new InvalidCredentials;
            }

            return [
                'two_factor_required' => false,
                'user' => $user,
                ...$issued,
            ];
        });
    }

    /**
     * Verify the first authentication factor without issuing tokens.
     */
    public function verifyCredentials(
        string $email,
        #[\SensitiveParameter] string $password
    ): User {
        $normalizedEmail = User::normalizeEmail($email);

        $candidate = User::query()
            ->where('email', $normalizedEmail)
            ->first();

        $verifiedUser = $candidate === null
            ? null
            : $this->passwordService->verifyForLogin(
                $candidate,
                $password
            );

        if ($verifiedUser === null) {
            if (
                $candidate === null
                || password_get_info(
                    $candidate->getAuthPassword()
                )['algoName'] !== 'argon2id'
            ) {
                $this->passwordService->hash(
                    'mealmind-dummy-password-verification'
                );
            }

            throw new InvalidCredentials;
        }

        return $verifiedUser;
    }
}
