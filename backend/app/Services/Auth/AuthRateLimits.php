<?php

namespace App\Services\Auth;

use App\Models\AuthRefreshToken;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class AuthRateLimits
{
    public static function register(): void
    {
        RateLimiter::for('auth-register', function (Request $request) {
            return self::limit('register', 'ip:'.$request->ip());
        });

        RateLimiter::for('auth-login', function (Request $request) {
            $email = $request->json('email');

            $normalized = is_string($email)
                ? User::normalizeEmail($email)
                : '';

            return [
                self::limit(
                    'login_ip',
                    'ip:'.$request->ip()
                ),
                self::limit(
                    'login',
                    'account:'.hash('sha256', $normalized)
                        .':'.$request->ip()
                ),
            ];
        });

        RateLimiter::for('auth-refresh', function (Request $request) {
            $rawToken = $request->cookie(
                config('security.cookie.name')
            );

            $service = app(RefreshTokenService::class);

            if (
                is_string($rawToken)
                && $service->isValidFormat($rawToken)
            ) {
                $sessionId = AuthRefreshToken::query()
                    ->where(
                        'token_hash',
                        $service->hash($rawToken)
                    )
                    ->value('session_id');

                if ($sessionId !== null) {
                    return self::limit(
                        'refresh',
                        'session:'.$sessionId
                    );
                }
            }

            return self::limit(
                'refresh',
                'unknown-session:'.$request->ip()
            );
        });

        RateLimiter::for('auth-logout', function (Request $request) {
            return self::limit(
                'logout',
                'ip:'.$request->ip()
            );
        });

        RateLimiter::for('auth-forgot-password', function (Request $request) {
            $email = $request->isJson()
                ? $request->json('email')
                : null;

            $normalized = is_string($email)
                ? User::normalizeEmail($email)
                : '';

            return [
                self::limit(
                    'forgot_password_ip',
                    'ip:'.$request->ip()
                ),
                self::limit(
                    'forgot_password',
                    'account:'.hash('sha256', $normalized)
                ),
            ];
        });

        RateLimiter::for('auth-reset-password', function (Request $request) {
            $email = $request->isJson()
                ? $request->json('email')
                : null;

            $normalized = is_string($email)
                ? User::normalizeEmail($email)
                : '';

            return self::limit(
                'reset_password',
                'account:'.hash('sha256', $normalized)
                    .':'.$request->ip()
            );
        });

        RateLimiter::for('authenticated-api', function (Request $request) {
            return self::limit(
                'authenticated',
                'user:'.$request->user()->getAuthIdentifier()
            );
        });

        // Keyed by the authenticated user, not the IP: must run after
        // AuthenticateJwt.
        RateLimiter::for('tasks-create', function (Request $request) {
            return self::limit(
                'tasks_create',
                'user:'.$request->user()->getAuthIdentifier()
            );
        });

        // Both run after AuthenticateJwt (#52).
        foreach (['themealdb-search' => 'themealdb_search', 'recipe-imports' => 'recipe_imports'] as $limiter => $name) {
            RateLimiter::for($limiter, function (Request $request) use ($name) {
                return self::limit(
                    $name,
                    'user:'.$request->user()->getAuthIdentifier()
                );
            });
        }

        // One shared budget per user for setup, confirm, DELETE 2fa and
        // recovery-codes (#26). Runs after AuthenticateJwt.
        RateLimiter::for('auth-2fa-manage', function (Request $request) {
            return self::limit(
                'two_factor_manage',
                'user:'.$request->user()->getAuthIdentifier()
            );
        });

        // Keyed by the challenge owner, so the budget covers all of the
        // user's challenges and a new challenge does not reset it (#26).
        // Unknown or malformed challenges fall back to the client IP.
        RateLimiter::for('auth-2fa-verify', function (Request $request) {
            $token = $request->isJson()
                ? $request->json('challenge_token')
                : null;

            $userId = is_string($token)
                ? app(TwoFactorChallengeService::class)->userIdFor($token)
                : null;

            return self::limit(
                'two_factor_verify',
                $userId !== null
                    ? 'user:'.$userId
                    : 'unknown-challenge:'.$request->ip()
            );
        });
    }

    private static function limit(
        string $name,
        string $key
    ): Limit {
        $settings = config('security.rate_limits.'.$name);

        return Limit::perSecond(
            $settings['attempts'],
            $settings['decay_seconds']
        )->by($key);
    }
}
