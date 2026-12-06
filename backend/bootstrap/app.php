<?php

use App\Http\Middleware\EnsureValidJson;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            EnsureValidJson::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Prevent credentials and SQL bindings from leaking into logs.
        $exceptions->report(function (Throwable $e) {
            $authRequest = app()->bound('request')
                && request()->is('api/auth/*');

            if (! ($e instanceof PDOException) && ! $authRequest) {
                return null;
            }

            Log::error('Security-sensitive operation failed.', [
                'exception_type' => $e::class,
            ]);

            return false;
        });

        // All "api/*" responses must be JSON, no matter what the client's
        // Accept header says (curl, misconfigured clients, etc.).
        $exceptions->shouldRenderJsonWhen(function (Request $request, Throwable $e) {
            if ($request->is('api/*')) {
                return true;
            }

            return $request->expectsJson();
        });

        // 422 - failed validation, with a field => messages map.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'validation_failed',
                    'message' => $e->getMessage(),
                    'details' => $e->errors(),
                ],
            ], 422);
        });

        // 404 - unknown route or model-binding miss under api/*.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'The requested resource was not found.',
                ],
            ], 404);
        });

        // 405 - route exists but not for this HTTP method. Laravel's own
        // default JSON rendering for this exception does not forward its
        // headers, so the "Allow" header (listing the methods that are
        // allowed) has to be copied across explicitly or clients lose it.
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'method_not_allowed',
                    'message' => 'The HTTP method used is not allowed for this endpoint.',
                ],
            ], 405, $e->getHeaders());
        });

        // Authentication failures from Laravel's native mechanisms.
        $exceptions->render(function (
            AuthenticationException $e,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'unauthenticated',
                    'message' => 'Authentication is required.',
                ],
            ], 401, [
                'WWW-Authenticate' => 'Bearer',
                'Cache-Control' => 'no-store',
            ]);
        });

        // Consistent API errors with original HTTP headers.
        $exceptions->render(function (
            HttpExceptionInterface $e,
            Request $request
        ) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e->getStatusCode();

            $error = match ($status) {
                400 => [
                    'code' => 'invalid_request',
                    'message' => 'The request is invalid.',
                ],
                401 => [
                    'code' => 'unauthenticated',
                    'message' => 'Authentication is required.',
                ],
                403 => [
                    'code' => 'forbidden',
                    'message' => 'Access is forbidden.',
                ],
                429 => [
                    'code' => 'too_many_requests',
                    'message' => 'Too many requests. Please try again later.',
                ],
                default => null,
            };

            if ($error === null) {
                return null;
            }

            $response = response()->json([
                'error' => $error,
            ], $status, $e->getHeaders());

            $response->headers->set(
                'Cache-Control',
                'no-store'
            );

            if (
                $status === 401
                && ! $response->headers->has('WWW-Authenticate')
            ) {
                $response->headers->set(
                    'WWW-Authenticate',
                    'Bearer'
                );
            }

            return $response;
        });

        // Fallback for anything truly unexpected on api/* (registered last,
        // after the specific handlers above, so it never shadows them).
        // HTTP exceptions not handled above retain their original status.
        // Explicit 500 responses and unexpected exceptions use the same
        // safe internal_error envelope.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() !== 500) {
                return null;
            }

            return response()->json([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'An unexpected error occurred.',
                ],
            ], 500);
        });
    })->create();
