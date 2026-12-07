<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidChallenge;
use App\Exceptions\Auth\InvalidCredentials;
use App\Exceptions\Auth\InvalidTwoFactorCode;
use App\Exceptions\Auth\TwoFactorStateConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorConfirmRequest;
use App\Http\Requests\Auth\TwoFactorReauthenticateRequest;
use App\Http\Requests\Auth\TwoFactorSetupRequest;
use App\Http\Requests\Auth\TwoFactorVerifyRequest;
use App\Models\AuthSession;
use App\Services\Auth\RefreshCookieService;
use App\Services\Auth\TwoFactorChallengeService;
use App\Services\Auth\TwoFactorManagementService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use LogicException;

/**
 * TOTP endpoints (#26). Secrets, otpauth URIs and recovery codes are
 * returned only in the responses that create them, always with
 * Cache-Control: no-store.
 */
class TwoFactorController extends Controller
{
    use RespondsWithAuthSession;

    public function setup(
        TwoFactorSetupRequest $request,
        TwoFactorManagementService $service
    ): JsonResponse {
        return $this->handle(function () use ($request, $service) {
            $result = $service->setup(
                $request->user(),
                $this->currentSession($request),
                $request->validated('current_password')
            );

            return [
                'secret' => $result['secret'],
                'otpauth_uri' => $result['otpauth_uri'],
                'expires_at' => $result['expires_at']
                    ->utc()
                    ->format('Y-m-d\TH:i:s\Z'),
            ];
        });
    }

    public function confirm(
        TwoFactorConfirmRequest $request,
        TwoFactorManagementService $service
    ): JsonResponse {
        return $this->handle(fn () => [
            'recovery_codes' => $service->confirm(
                $request->user(),
                $this->currentSession($request),
                $request->validated('code')
            ),
        ]);
    }

    public function disable(
        TwoFactorReauthenticateRequest $request,
        TwoFactorManagementService $service
    ): JsonResponse {
        return $this->handle(function () use ($request, $service) {
            $service->disable(
                $request->user(),
                $this->currentSession($request),
                $request->validated('current_password'),
                $request->validated('code'),
                $request->validated('recovery_code')
            );

            return ['success' => true];
        });
    }

    public function regenerateRecoveryCodes(
        TwoFactorReauthenticateRequest $request,
        TwoFactorManagementService $service
    ): JsonResponse {
        return $this->handle(fn () => [
            'recovery_codes' => $service->regenerateRecoveryCodes(
                $request->user(),
                $this->currentSession($request),
                $request->validated('current_password'),
                $request->validated('code'),
                $request->validated('recovery_code')
            ),
        ]);
    }

    public function verify(
        TwoFactorVerifyRequest $request,
        TwoFactorChallengeService $service,
        RefreshCookieService $refreshCookieService
    ): JsonResponse {
        try {
            $result = $service->verify(
                $request->validated('challenge_token'),
                $request->validated('code'),
                $request->validated('recovery_code')
            );
        } catch (InvalidChallenge|InvalidTwoFactorCode $exception) {
            return $this->authErrorResponse(
                $exception->errorCode,
                $exception->getMessage(),
                401
            );
        }

        // The cookie is attached only after the transaction committed.
        return $this->sessionResponse(
            $request,
            $result,
            $refreshCookieService
        );
    }

    /**
     * @param  Closure(): array<string, mixed>  $operation
     */
    private function handle(Closure $operation): JsonResponse
    {
        try {
            $data = $operation();
        } catch (InvalidAuthSession $exception) {
            // The session became invalid while the request was running;
            // same response as AuthenticateJwt.
            return $this->authErrorResponse(
                $exception->errorCode,
                $exception->getMessage(),
                401,
                ['WWW-Authenticate' => 'Bearer error="invalid_token"']
            );
        } catch (InvalidCredentials|InvalidTwoFactorCode $exception) {
            // Failed re-authentication, not a lost session.
            return $this->authErrorResponse(
                $exception->errorCode,
                $exception->getMessage(),
                401
            );
        } catch (TwoFactorStateConflict $exception) {
            return $this->authErrorResponse(
                $exception->errorCode,
                $exception->getMessage(),
                409
            );
        }

        return response()->json(['data' => $data])
            ->header('Cache-Control', 'no-store');
    }

    private function currentSession(Request $request): AuthSession
    {
        $session = $request->attributes->get('mealmind.auth_session');

        if (! $session instanceof AuthSession) {
            throw new LogicException(
                'The TOTP endpoints require AuthenticateJwt.'
            );
        }

        return $session;
    }
}
