<?php

namespace App\Http\Controllers\Auth;

use App\Http\Resources\UserResource;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\Auth\RefreshCookieService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Shared response of a completed login: POST /api/auth/login without
 * TOTP and POST /api/auth/2fa/verify (#26).
 */
trait RespondsWithAuthSession
{
    /**
     * @param  array{
     *     user: User,
     *     session: AuthSession,
     *     access_token: string,
     *     expires_in: int,
     *     refresh_token: string
     * }  $result
     */
    protected function sessionResponse(
        Request $request,
        array $result,
        RefreshCookieService $refreshCookieService
    ): JsonResponse {
        $response = response()->json([
            'data' => [
                'two_factor_required' => false,
                'access_token' => $result['access_token'],
                'token_type' => 'Bearer',
                'expires_in' => $result['expires_in'],
                'session_expires_at' => $result['session']
                    ->expires_at
                    ->utc()
                    ->format('Y-m-d\TH:i:s\Z'),
                'user' => (new UserResource($result['user']))
                    ->resolve($request),
            ],
        ])->header('Cache-Control', 'no-store');

        $response->headers->setCookie(
            $refreshCookieService->create(
                $result['refresh_token'],
                $result['session']
            )
        );

        return $response;
    }

    protected function authErrorResponse(
        string $code,
        string $message,
        int $status,
        array $headers = []
    ): JsonResponse {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], $status, $headers)->header('Cache-Control', 'no-store');
    }
}
