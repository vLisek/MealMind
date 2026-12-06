<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Auth\InvalidRefreshToken;
use App\Http\Controllers\Controller;
use App\Services\Auth\RefreshCookieService;
use App\Services\Auth\RefreshSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function refresh(
        Request $request,
        RefreshSessionService $sessionService,
        RefreshCookieService $cookieService
    ): JsonResponse {
        try {
            $result = $sessionService->refresh(
                $request->cookie(config('security.cookie.name'))
            );
        } catch (InvalidRefreshToken $exception) {
            $response = response()->json([
                'error' => [
                    'code' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ],
            ], 401)->header('Cache-Control', 'no-store');

            $response->headers->setCookie(
                $cookieService->clear()
            );

            return $response;
        }

        $response = response()->json([
            'data' => [
                'access_token' => $result['access_token'],
                'token_type' => 'Bearer',
                'expires_in' => $result['expires_in'],
                'session_expires_at' => $result['session']
                    ->expires_at
                    ->utc()
                    ->format('Y-m-d\TH:i:s\Z'),
            ],
        ])->header('Cache-Control', 'no-store');

        $response->headers->setCookie(
            $cookieService->create(
                $result['refresh_token'],
                $result['session']
            )
        );

        return $response;
    }

    public function logout(
        Request $request,
        RefreshSessionService $sessionService,
        RefreshCookieService $cookieService
    ): JsonResponse {
        $sessionService->logout(
            $request->cookie(config('security.cookie.name'))
        );

        $response = response()->json([
            'data' => [
                'success' => true,
            ],
        ])->header('Cache-Control', 'no-store');

        $response->headers->setCookie(
            $cookieService->clear()
        );

        return $response;
    }
}
