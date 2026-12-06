<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiErrorHandlingTest extends TestCase
{
    public function test_unknown_api_route_returns_unified_404(): void
    {
        $response = $this->get('/api/does-not-exist');

        $response
            ->assertStatus(404)
            ->assertExactJson([
                'error' => [
                    'code' => 'not_found',
                    'message' => 'The requested resource was not found.',
                ],
            ]);
    }

    public function test_api_errors_are_rendered_as_json_even_when_client_does_not_ask_for_it(): void
    {
        // Simulates a client (e.g. a browser navigating directly, or a
        // misconfigured HTTP client) that does not send an Accept header
        // asking for JSON. The api/* contract must still return JSON.
        $response = $this->withHeaders(['Accept' => 'text/html'])
            ->get('/api/does-not-exist');

        $response
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('error.code', 'not_found');
    }

    public function test_validation_errors_return_422_with_field_details(): void
    {
        // Temporary route, local to this test, used only to exercise the
        // global validation-error rendering - no real endpoint performs
        // validation yet at this stage of the project.
        Route::post('api/_test/validate', function (Request $request) {
            $request->validate([
                'name' => ['required', 'string'],
            ]);

            return response()->json(['data' => ['ok' => true]]);
        });

        $response = $this->postJson('/api/_test/validate', []);

        $response
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure([
                'error' => ['code', 'message', 'details' => ['name']],
            ]);
    }

    public function test_unexpected_errors_return_unified_500(): void
    {
        // Temporary route, local to this test, used only to exercise the
        // global fallback handler for unanticipated exceptions.
        Route::get('api/_test/boom', function () {
            throw new RuntimeException('boom');
        });

        $response = $this->get('/api/_test/boom');

        $response
            ->assertStatus(500)
            ->assertExactJson([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'An unexpected error occurred.',
                ],
            ]);
    }

    public function test_database_exception_does_not_log_sensitive_bindings(): void
    {
        Log::spy();

        Route::get('/api/_test/database-error', function () {
            throw new QueryException(
                'pgsql',
                'select * from users where password = ?',
                ['sensitive-test-value'],
                new RuntimeException('Sensitive database error.')
            );
        });

        $this->getJson('/api/_test/database-error')
            ->assertInternalServerError()
            ->assertExactJson([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'An unexpected error occurred.',
                ],
            ]);

        Log::shouldHaveReceived('error')
            ->once()
            ->with('Security-sensitive operation failed.', [
                'exception_type' => QueryException::class,
            ]);
    }

    public function test_auth_exception_does_not_log_sensitive_message(): void
    {
        Log::spy();

        Route::get('/api/auth/_test/error', function () {
            throw new RuntimeException(
                'Sensitive authentication value.'
            );
        });

        $this->getJson('/api/auth/_test/error')
            ->assertInternalServerError()
            ->assertExactJson([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'An unexpected error occurred.',
                ],
            ]);

        Log::shouldHaveReceived('error')
            ->once()
            ->with('Security-sensitive operation failed.', [
                'exception_type' => RuntimeException::class,
            ]);
    }

    public function test_explicit_http_500_returns_the_same_safe_envelope(): void
    {
        // An explicit abort(500) is a Symfony HttpExceptionInterface, unlike
        // a plain RuntimeException above - it must still be wrapped in the
        // same safe envelope rather than falling through to Laravel's
        // default rendering, which could leak the raw exception message.
        Route::get('api/_test/explicit-boom', function () {
            abort(500, 'Something only the server should know about.');
        });

        $response = $this->get('/api/_test/explicit-boom');

        $response
            ->assertStatus(500)
            ->assertExactJson([
                'error' => [
                    'code' => 'internal_error',
                    'message' => 'An unexpected error occurred.',
                ],
            ]);
    }
}
