<?php

namespace App\Http\Middleware;

use App\Exceptions\Auth\InvalidAccessToken;
use App\Exceptions\Auth\InvalidAuthSession;
use Closure;
use Illuminate\Auth\RequestGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Optional Bearer JWT authentication for endpoints whose access depends on the
 * resource's own visibility (e.g. `GET /api/recipes/{recipe}/image`).
 *
 * - Missing `Authorization` header: continues as guest (`$request->user() === null`).
 * - Present but invalid/expired/revoked header: returns 401 before route-model
 *   binding so clients can refresh tokens cleanly and resource existence is not leaked.
 */
class AuthenticateJwtOptional
{
    public function handle(Request $request, Closure $next): Response
    {
        $previousGuard = Auth::getDefaultDriver();
        /** @var RequestGuard $guard */
        $guard = Auth::guard('api');

        $guard->setRequest($request);
        $guard->forgetUser();
        $request->attributes->remove('mealmind.auth_session');

        try {
            if ($request->headers->all('Authorization') === []) {
                Auth::shouldUse('api');

                return $next($request);
            }

            try {
                $user = $guard->user();
            } catch (InvalidAccessToken|InvalidAuthSession $exception) {
                return response()->json([
                    'error' => [
                        'code' => $exception->errorCode,
                        'message' => $exception->getMessage(),
                    ],
                ], 401, [
                    'WWW-Authenticate' => 'Bearer error="invalid_token"',
                    'Cache-Control' => 'no-store',
                ]);
            }

            if ($user === null) {
                return response()->json([
                    'error' => [
                        'code' => 'invalid_token',
                        'message' => 'The access token is invalid.',
                    ],
                ], 401, [
                    'WWW-Authenticate' => 'Bearer error="invalid_token"',
                    'Cache-Control' => 'no-store',
                ]);
            }

            Auth::shouldUse('api');

            return $next($request);
        } finally {
            $guard->forgetUser();
            Auth::shouldUse($previousGuard);
        }
    }
}
