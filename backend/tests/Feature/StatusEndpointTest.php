<?php

namespace Tests\Feature;

use Tests\TestCase;

class StatusEndpointTest extends TestCase
{
    public function test_status_endpoint_returns_wrapped_envelope(): void
    {
        $response = $this->get('/api/status');

        $response
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([
                'data' => [
                    'status' => 'ok',
                ],
            ]);
    }

    public function test_disallowed_method_on_status_endpoint_returns_unified_405(): void
    {
        $response = $this->postJson('/api/status');

        $response
            ->assertStatus(405)
            ->assertExactJson([
                'error' => [
                    'code' => 'method_not_allowed',
                    'message' => 'The HTTP method used is not allowed for this endpoint.',
                ],
            ]);
    }
}
