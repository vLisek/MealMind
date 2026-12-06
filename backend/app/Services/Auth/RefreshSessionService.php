<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidRefreshToken;
use App\Models\AuthRefreshToken;
use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RefreshSessionService
{
    public function __construct(
        private readonly JwtService $jwtService,
        private readonly RefreshTokenService $refreshTokenService,
    ) {}

    public function refresh(
        #[\SensitiveParameter] mixed $rawToken
    ): array {
        $hash = $this->resolveHash($rawToken);

        if ($hash === null) {
            throw new InvalidRefreshToken;
        }

        $result = DB::transaction(function () use ($hash) {
            $context = $this->lockContext($hash);

            if ($context === null) {
                return new InvalidRefreshToken;
            }

            [$user, $session, $token] = $context;

            $now = now('UTC')->toImmutable()->startOfSecond();

            if (
                $session->isRevoked()
                || $session->auth_version !== $user->auth_version
            ) {
                return new InvalidRefreshToken('session_revoked');
            }

            if ($session->expires_at <= $now) {
                return new InvalidRefreshToken('session_expired');
            }

            if ($token->isUsed()) {
                $session->forceFill([
                    'revoked_at' => $now,
                    'revocation_reason' => 'refresh_token_reused',
                ])->save();

                return new InvalidRefreshToken(
                    'refresh_token_reused'
                );
            }

            $token->forceFill([
                'used_at' => $now,
            ])->save();

            $newRawToken = $this->refreshTokenService->generate();

            $newToken = new AuthRefreshToken;

            $newToken->forceFill([
                'session_id' => $session->id,
                'token_hash' => $this->refreshTokenService->hash(
                    $newRawToken
                ),
                'created_at' => $now,
            ])->save();

            $session->forceFill([
                'last_refreshed_at' => $now,
            ])->save();

            $access = $this->jwtService->issue($session);

            return [
                'session' => $session,
                'access_token' => $access['access_token'],
                'expires_in' => $access['expires_in'],
                'refresh_token' => $newRawToken,
            ];
        });

        // Replay revocation must be committed before returning an error.
        if ($result instanceof InvalidRefreshToken) {
            throw $result;
        }

        return $result;
    }

    public function logout(
        #[\SensitiveParameter] mixed $rawToken
    ): void {
        $hash = $this->resolveHash($rawToken);

        if ($hash === null) {
            return;
        }

        DB::transaction(function () use ($hash) {
            $context = $this->lockContext($hash);

            if ($context === null) {
                return;
            }

            [$user, $session] = $context;

            if (
                $session->isRevoked()
                || $session->isExpired()
                || $session->auth_version !== $user->auth_version
            ) {
                return;
            }

            $session->forceFill([
                'revoked_at' => now('UTC')
                    ->toImmutable()
                    ->startOfSecond(),
                'revocation_reason' => 'logout',
            ])->save();
        });
    }

    private function resolveHash(
        #[\SensitiveParameter] mixed $rawToken
    ): ?string {
        if (
            ! is_string($rawToken)
            || ! $this->refreshTokenService->isValidFormat($rawToken)
        ) {
            return null;
        }

        return $this->refreshTokenService->hash($rawToken);
    }

    /**
     * Must be called inside a database transaction.
     *
     * @return array{User, AuthSession, AuthRefreshToken}|null
     */
    private function lockContext(
        #[\SensitiveParameter] string $hash
    ): ?array {
        $locator = DB::table('auth_refresh_tokens')
            ->join(
                'auth_sessions',
                'auth_sessions.id',
                '=',
                'auth_refresh_tokens.session_id'
            )
            ->where('auth_refresh_tokens.token_hash', $hash)
            ->first([
                'auth_refresh_tokens.id as token_id',
                'auth_sessions.id as session_id',
                'auth_sessions.user_id',
            ]);

        if ($locator === null) {
            return null;
        }

        // Shared lock order: users -> auth_sessions -> auth_refresh_tokens.
        $user = User::query()
            ->whereKey($locator->user_id)
            ->lockForUpdate()
            ->first();

        if ($user === null) {
            return null;
        }

        $session = AuthSession::query()
            ->whereKey($locator->session_id)
            ->where('user_id', $user->id)
            ->lockForUpdate()
            ->first();

        if ($session === null) {
            return null;
        }

        $token = AuthRefreshToken::query()
            ->whereKey($locator->token_id)
            ->where('session_id', $session->id)
            ->where('token_hash', $hash)
            ->lockForUpdate()
            ->first();

        if ($token === null) {
            return null;
        }

        return [$user, $session, $token];
    }
}
