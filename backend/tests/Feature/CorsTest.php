<?php

namespace Tests\Feature;

use Tests\TestCase;

class CorsTest extends TestCase
{
    public function test_preflight_request_for_allowed_origin_is_accepted(): void
    {
        $origin = config('cors.allowed_origins')[0];

        $response = $this->call('OPTIONS', '/api/status', [], [], [], [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'Content-Type',
        ]);

        $response
            ->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', $origin)
            ->assertHeader('Access-Control-Allow-Methods', 'GET, POST, PATCH, DELETE, OPTIONS')
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_cors_header_never_reflects_a_disallowed_origin(): void
    {
        $configuredOrigin = config('cors.allowed_origins')[0];
        $attackerOrigin = 'https://attacker.example';

        $this->assertNotSame(
            $configuredOrigin,
            $attackerOrigin,
            'Test fixture is invalid: the attacker origin must differ from the configured one.'
        );

        // With exactly one configured origin, Laravel's CORS middleware
        // always returns that one static value, whatever Origin the client
        // actually sent - it never reflects the submitted Origin. This is
        // still secure, because browsers independently compare the header
        // to their own origin and block on a mismatch, but it does mean we
        // cannot assert "header absent for a disallowed origin" here;
        // instead we assert the header can never be attacker-controlled.
        $response = $this->get('/api/status', ['Origin' => $attackerOrigin]);

        $response
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', $configuredOrigin);
    }

    public function test_cors_header_is_present_even_without_an_origin_header(): void
    {
        $configuredOrigin = config('cors.allowed_origins')[0];

        $response = $this->get('/api/status');

        $response
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', $configuredOrigin);
    }
}
