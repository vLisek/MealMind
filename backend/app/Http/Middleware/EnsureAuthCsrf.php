<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAuthCsrf
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $origins = $request->headers->all('Origin');
        $contentTypes = $request->headers->all('Content-Type');
        $csrfHeaders = $request->headers->all('X-MealMind-CSRF');

        $origin = $origins[0] ?? null;

        $contentType = strtolower(trim(explode(
            ';',
            $contentTypes[0] ?? '',
            2
        )[0]));

        if (
            count($origins) !== 1
            || count($contentTypes) !== 1
            || $csrfHeaders !== ['1']
            || $origin === null
            || $origin === ''
            || $origin === 'null'
            || $origin === '*'
            || ! in_array(
                $origin,
                config('cors.allowed_origins', []),
                true
            )
            || $contentType !== 'application/json'
        ) {
            return response()->json([
                'error' => [
                    'code' => 'csrf_failed',
                    'message' => 'CSRF validation failed.',
                ],
            ], 403)->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
