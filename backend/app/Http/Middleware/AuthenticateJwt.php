<?php

namespace App\Http\Middleware;

use App\Exceptions\Auth\InvalidAccessToken;
use App\Exceptions\Auth\InvalidAuthSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateJwt
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $previousGuard = Auth::getDefaultDriver();

        $guard = Auth::guard('api');

        $guard->setRequest($request);
        $guard->forgetUser();

        $request->attributes->remove(
            'mealmind.auth_session'
        );

        try {
            try {
                $user = $guard->user();
            } catch (
                InvalidAccessToken|InvalidAuthSession $exception
            ) {
                return $this->reject(
                    $exception->errorCode,
                    $exception->getMessage()
                );
            }

            if ($user === null) {
                return $this->reject(
                    'unauthenticated',
                    'Authentication is required.'
                );
            }

            Auth::shouldUse('api');

            return $next($request);
        } finally {
            $guard->forgetUser();

            Auth::shouldUse($previousGuard);
        }
    }

    private function reject(
        string $code,
        string $message
    ): Response {
        $challenge = $code === 'unauthenticated'
            ? 'Bearer'
            : 'Bearer error="invalid_token"';

        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ], 401, [
            'WWW-Authenticate' => $challenge,
            'Cache-Control' => 'no-store',
        ]);
    }
}
