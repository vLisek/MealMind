<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidChallenge;
use App\Exceptions\Auth\InvalidTwoFactorCode;
use App\Models\AuthChallenge;
use App\Models\AuthSession;
use App\Models\User;
use App\Models\UserTwoFactor;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Second step of the login (#26).
 *
 * The challenge token is an opaque random value (32 bytes, Base64URL),
 * stored only as SHA-256. It is not a JWT and is accepted exclusively by
 * POST /api/auth/2fa/verify.
 */
class TwoFactorChallengeService
{
    private readonly int $ttl;

    private readonly int $tokenBytes;

    public function __construct(
        private readonly SecondFactorVerifier $verifier,
        private readonly AuthSessionService $authSessionService,
    ) {
        $ttl = config('security.two_factor.challenge_ttl_seconds');
        $bytes = config('security.two_factor.challenge_token_bytes');

        if (! is_int($ttl) || $ttl < 1 || $ttl > 300 || $bytes !== 32) {
            throw new LogicException(
                'Invalid two-factor challenge configuration.'
            );
        }

        $this->ttl = $ttl;
        $this->tokenBytes = $bytes;
    }

    /**
     * Issue a challenge for a user whose password was just verified.
     * Must run inside the transaction that holds the user's lock.
     *
     * @return array{challenge_token: string, expires_in: int}
     */
    public function issue(User $lockedUser): array
    {
        $now = now('UTC')->toImmutable()->startOfSecond();
        $token = $this->encode(random_bytes($this->tokenBytes));

        $challenge = new AuthChallenge;

        $challenge->forceFill([
            'user_id' => $lockedUser->id,
            'token_hash' => hash('sha256', $token),
            'auth_version' => $lockedUser->auth_version,
            'purpose' => AuthChallenge::PURPOSE_TWO_FACTOR_LOGIN,
            'attempts' => 0,
            'created_at' => $now,
            'expires_at' => $now->addSeconds($this->ttl),
        ])->save();

        return [
            'challenge_token' => $token,
            'expires_in' => $this->ttl,
        ];
    }

    /**
     * Owner of a well-formed challenge token, used for rate limiting.
     */
    public function userIdFor(
        #[\SensitiveParameter] string $token
    ): ?int {
        if (! $this->isValidFormat($token)) {
            return null;
        }

        $userId = AuthChallenge::query()
            ->where('token_hash', hash('sha256', $token))
            ->value('user_id');

        return $userId === null ? null : (int) $userId;
    }

    /**
     * Exchange a challenge and a second factor for a full session.
     *
     * A failed attempt is committed before the error is raised, so the
     * attempt counter survives the error response. A failure while
     * creating the session rolls back the use of the challenge and of
     * the TOTP / recovery code.
     *
     * @return array{
     *     user: User,
     *     session: AuthSession,
     *     access_token: string,
     *     expires_in: int,
     *     refresh_token: string
     * }
     */
    public function verify(
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] ?string $code,
        #[\SensitiveParameter] ?string $recoveryCode
    ): array {
        $userId = $this->userIdFor($token);

        if ($userId === null) {
            throw new InvalidChallenge;
        }

        $tokenHash = hash('sha256', $token);

        try {
            $outcome = DB::transaction(function () use (
                $userId,
                $tokenHash,
                $code,
                $recoveryCode
            ) {
                // Lock order: users -> user_two_factors -> auth_challenges
                // -> two_factor_recovery_codes -> auth_sessions.
                $user = User::query()
                    ->whereKey($userId)
                    ->lockForUpdate()
                    ->first();

                if ($user === null) {
                    return 'invalid_challenge';
                }

                $twoFactor = UserTwoFactor::query()
                    ->whereKey($user->id)
                    ->lockForUpdate()
                    ->first();

                $challenge = AuthChallenge::query()
                    ->where('token_hash', $tokenHash)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if (
                    $challenge === null
                    || $challenge->consumed_at !== null
                    || $challenge->attempts >= AuthChallenge::MAX_ATTEMPTS
                    || $challenge->purpose !== AuthChallenge::PURPOSE_TWO_FACTOR_LOGIN
                    || $challenge->auth_version !== $user->auth_version
                    || $twoFactor === null
                    || ! $twoFactor->isConfirmed()
                ) {
                    return 'invalid_challenge';
                }

                if ($challenge->isExpired()) {
                    return 'challenge_expired';
                }

                if (! $this->verifier->verifyAndConsume(
                    $user,
                    $twoFactor,
                    $code,
                    $recoveryCode
                )) {
                    // Persisted on commit; the error is raised afterwards.
                    AuthChallenge::query()
                        ->whereKey($challenge->id)
                        ->whereNull('consumed_at')
                        ->where('attempts', '<', AuthChallenge::MAX_ATTEMPTS)
                        ->increment('attempts');

                    return 'invalid_two_factor_code';
                }

                $consumed = AuthChallenge::query()
                    ->whereKey($challenge->id)
                    ->whereNull('consumed_at')
                    ->update([
                        'consumed_at' => now('UTC')->toImmutable()->startOfSecond(),
                    ]);

                if ($consumed !== 1) {
                    throw new LogicException(
                        'The locked challenge could not be consumed.'
                    );
                }

                return [
                    'user' => $user,
                    ...$this->authSessionService->create($user),
                ];
            });
        } catch (InvalidAuthSession) {
            throw new InvalidChallenge;
        }

        return match ($outcome) {
            'invalid_challenge' => throw new InvalidChallenge,
            'challenge_expired' => throw new InvalidChallenge('challenge_expired'),
            'invalid_two_factor_code' => throw new InvalidTwoFactorCode,
            default => $outcome,
        };
    }

    private function isValidFormat(
        #[\SensitiveParameter] string $token
    ): bool {
        if (preg_match('/^[A-Za-z0-9_-]{43}$/D', $token) !== 1) {
            return false;
        }

        $decoded = base64_decode(strtr($token, '-_', '+/').'=', true);

        return $decoded !== false
            && strlen($decoded) === $this->tokenBytes
            && $this->encode($decoded) === $token;
    }

    private function encode(
        #[\SensitiveParameter] string $bytes
    ): string {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
