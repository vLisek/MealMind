<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Auth\InvalidCredentials;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\LoginService;
use App\Services\Auth\RefreshCookieService;
use Illuminate\Http\JsonResponse;

class LoginController extends Controller
{
    use RespondsWithAuthSession;

    public function __invoke(
        LoginRequest $request,
        LoginService $loginService,
        RefreshCookieService $refreshCookieService
    ): JsonResponse {
        try {
            $result = $loginService->login(
                $request->validated('email'),
                $request->validated('password')
            );
        } catch (InvalidCredentials $exception) {
            return $this->authErrorResponse(
                $exception->errorCode,
                $exception->getMessage(),
                401
            );
        }

        // Confirmed TOTP (#26): only a second-step challenge, no access
        // token and no refresh cookie.
        if ($result['two_factor_required']) {
            return response()->json([
                'data' => [
                    'two_factor_required' => true,
                    'challenge_token' => $result['challenge_token'],
                    'expires_in' => $result['expires_in'],
                ],
            ])->header('Cache-Control', 'no-store');
        }

        return $this->sessionResponse(
            $request,
            $result,
            $refreshCookieService
        );
    }
}
