<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidCredentials;
use App\Models\AuthSession;
use App\Models\User;

class LoginService
{
    public function __construct(
        private readonly PasswordService $passwordService,
        private readonly AuthSessionService $authSessionService,
    ) {}

    /**
     * @return array{
     *     user: User,
     *     session: AuthSession,
     *     access_token: string,
     *     expires_in: int,
     *     refresh_token: string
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

        // Issue #26: check confirmed TOTP and issue a login challenge
        // instead of creating a session when a second factor is required.

        try {
            $issued = $this->authSessionService->create(
                $verifiedUser
            );
        } catch (InvalidAuthSession) {
            throw new InvalidCredentials;
        }

        return [
            'user' => $verifiedUser,
            ...$issued,
        ];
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
