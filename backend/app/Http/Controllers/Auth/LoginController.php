<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Auth\InvalidCredentials;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\Auth\LoginService;
use App\Services\Auth\RefreshCookieService;
use Illuminate\Http\JsonResponse;

class LoginController extends Controller
{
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
            return response()->json([
                'error' => [
                    'code' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ],
            ], 401)->header('Cache-Control', 'no-store');
        }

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
}
