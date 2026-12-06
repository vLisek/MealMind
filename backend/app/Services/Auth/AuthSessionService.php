<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidAccessToken;
use App\Exceptions\Auth\InvalidAuthSession;
use App\Models\AuthRefreshToken;
use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class AuthSessionService
{
    private readonly int $sessionTtl;

    public function __construct(
        private readonly JwtService $jwtService,
        private readonly RefreshTokenService $refreshTokenService,
    ) {
        $ttl = config('security.session.ttl_seconds');

        if (! is_int($ttl) || $ttl < 1 || $ttl > 604800) {
            throw new LogicException(
                'Invalid authentication session TTL configuration.'
            );
        }

        $this->sessionTtl = $ttl;
    }

    /**
     * Create a session for a previously authenticated user.
     *
     * @return array{
     *     session: AuthSession,
     *     access_token: string,
     *     expires_in: int,
     *     refresh_token: string
     * }
     */
    public function create(
        #[\SensitiveParameter] User $verifiedUser
    ): array {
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
                throw new InvalidAuthSession;
            }

            $now = now('UTC')->toImmutable()->startOfSecond();

            $session = new AuthSession;

            $session->forceFill([
                'user_id' => $user->id,
                'auth_version' => $user->auth_version,
                'created_at' => $now,
                'expires_at' => $now->addSeconds($this->sessionTtl),
            ]);

            $session->save();

            $rawRefreshToken = $this->refreshTokenService->generate();

            $refreshToken = new AuthRefreshToken;

            $refreshToken->forceFill([
                'session_id' => $session->id,
                'token_hash' => $this->refreshTokenService->hash(
                    $rawRefreshToken
                ),
                'created_at' => $now,
            ]);

            $refreshToken->save();

            $access = $this->jwtService->issue($session);

            return [
                'session' => $session,
                'access_token' => $access['access_token'],
                'expires_in' => $access['expires_in'],
                'refresh_token' => $rawRefreshToken,
            ];
        });
    }

    /**
     * Validate an access token and its current database session.
     *
     * @return array{user: User, session: AuthSession}
     */
    public function authenticate(
        #[\SensitiveParameter] string $rawAccessToken
    ): array {
        $claims = $this->jwtService->validate($rawAccessToken);

        return DB::transaction(function () use ($claims) {
            // Keep the shared lock order: users -> auth_sessions.
            $user = User::query()
                ->whereKey($claims['user_id'])
                ->sharedLock()
                ->first();

            if ($user === null) {
                throw new InvalidAuthSession;
            }

            $session = AuthSession::query()
                ->whereKey($claims['session_id'])
                ->where('user_id', $user->id)
                ->sharedLock()
                ->first();

            if (
                $session === null
                || $session->isRevoked()
                || $session->auth_version !== $user->auth_version
            ) {
                throw new InvalidAuthSession;
            }

            if ($session->isExpired()) {
                throw new InvalidAuthSession('session_expired');
            }

            // The token may have expired while waiting for a lock.
            if ($claims['expires_at'] <= now('UTC')) {
                throw new InvalidAccessToken('token_expired');
            }

            return [
                'user' => $user,
                'session' => $session,
            ];
        });
    }
}
