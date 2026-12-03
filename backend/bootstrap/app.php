<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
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
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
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

        // Fallback for anything truly unexpected on api/* (registered last,
        // after the specific handlers above, so it never shadows them).
        // Any other HTTP exception (401/403/429/...) is left to Laravel's
        // default JSON rendering rather than being flattened to 500 - none
        // of those status codes are in scope for this contract yet, since
        // there is no auth or rate limiting on these routes. An *explicit*
        // 500 (e.g. abort(500) or `throw new HttpException(500, ...)`) is
        // still wrapped in the same safe envelope as any other unexpected
        // error, since from the client's point of view both are the same
        // thing.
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
