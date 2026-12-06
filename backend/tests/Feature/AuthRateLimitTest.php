<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\AuthSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);
    }

    private function csrfHeaders(): array
    {
        return [
            'Origin' => config('cors.allowed_origins')[0],
            'X-MealMind-CSRF' => '1',
        ];
    }

    private function assertRateLimited(
        TestResponse $response
    ): void {
        $response->assertStatus(429)
            ->assertJsonPath(
                'error.code',
                'too_many_requests'
            )
            ->assertHeader('Retry-After');

        $this->assertGreaterThan(
            0,
            (int) $response->headers->get('Retry-After')
        );
    }

    private function cookieRequest(
        string $action,
        ?string $token = null
    ): TestResponse {
        return $this->call(
            'POST',
            '/api/auth/'.$action,
            [],
            $token === null
                ? []
                : ['mealmind_refresh' => $token],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ORIGIN' => config('cors.allowed_origins')[0],
                'HTTP_X_MEALMIND_CSRF' => '1',
            ],
            '{}'
        );
    }

    public function test_csrf_failures_do_not_consume_the_login_rate_limit(): void
    {
        config([
            'security.rate_limits.login.attempts' => 1,
            'security.rate_limits.login_ip.attempts' => 1,
        ]);

        // No Origin / X-MealMind-CSRF headers: every attempt must be
        // rejected by the CSRF check (403) and never reach the limiter.
        foreach (range(1, 3) as $_) {
            $this->postJson('/api/auth/login', [
                'email' => 'victim@example.com',
                'password' => 'irrelevant',
            ])->assertForbidden()
                ->assertJsonPath('error.code', 'csrf_failed');
        }
    }

    public function test_registration_is_rate_limited_by_ip(): void
    {
        config([
            'security.rate_limits.register.attempts' => 1,
        ]);

        $this->postJson('/api/auth/register', [])
            ->assertUnprocessable();

        $this->assertRateLimited(
            $this->postJson('/api/auth/register', [])
        );
    }

    public function test_login_limit_uses_normalized_email(): void
    {
        config([
            'security.rate_limits.login.attempts' => 1,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'TEST@EXAMPLE.COM',
            'password' => 'incorrect-password',
        ], $this->csrfHeaders())->assertUnauthorized();

        $this->assertRateLimited(
            $this->postJson('/api/auth/login', [
                'email' => ' test@example.com ',
                'password' => 'incorrect-password',
            ], $this->csrfHeaders())
        );

        $this->postJson('/api/auth/login', [
            'email' => 'other@example.com',
            'password' => 'incorrect-password',
        ], $this->csrfHeaders())->assertUnauthorized();
    }

    public function test_login_ip_limit_covers_multiple_accounts(): void
    {
        config([
            'security.rate_limits.login_ip.attempts' => 1,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'first@example.com',
            'password' => 'incorrect-password',
        ], $this->csrfHeaders())->assertUnauthorized();

        $this->assertRateLimited(
            $this->postJson('/api/auth/login', [
                'email' => 'second@example.com',
                'password' => 'incorrect-password',
            ], $this->csrfHeaders())
        );
    }

    public function test_refresh_limit_survives_token_rotation(): void
    {
        config([
            'security.rate_limits.refresh.attempts' => 1,
        ]);

        $user = User::factory()->create();

        $service = app(AuthSessionService::class);

        $first = $service->create($user);
        $second = $service->create($user);

        $response = $this->cookieRequest(
            'refresh',
            $first['refresh_token']
        )->assertOk();

        $newToken = $response->headers
            ->getCookies()[0]
            ->getValue();

        $this->assertRateLimited(
            $this->cookieRequest('refresh', $newToken)
        );

        $this->cookieRequest(
            'refresh',
            $second['refresh_token']
        )->assertOk();

        $this->assertNull(
            $first['session']->refresh()->revoked_at
        );
    }

    public function test_unknown_refresh_tokens_have_ip_limit(): void
    {
        config([
            'security.rate_limits.refresh.attempts' => 1,
        ]);

        $this->cookieRequest('refresh', 'invalid-one')
            ->assertUnauthorized();

        $this->assertRateLimited(
            $this->cookieRequest('refresh', 'invalid-two')
        );
    }

    public function test_logout_is_rate_limited(): void
    {
        config([
            'security.rate_limits.logout.attempts' => 1,
        ]);

        $this->cookieRequest('logout')->assertOk();

        $this->assertRateLimited(
            $this->cookieRequest('logout')
        );
    }

    public function test_authenticated_limit_is_shared_by_user_sessions(): void
    {
        config([
            'security.rate_limits.authenticated.attempts' => 1,
        ]);

        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $service = app(AuthSessionService::class);

        $first = $service->create($user);
        $second = $service->create($user);
        $other = $service->create($otherUser);

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$first['access_token'],
        ])->assertOk();

        $this->assertRateLimited(
            $this->getJson('/api/auth/me', [
                'Authorization' => 'Bearer '.$second['access_token'],
            ])
        );

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$other['access_token'],
        ])->assertOk();
    }

    public function test_malformed_json_returns_unified_400(): void
    {
        $this->call(
            'POST',
            '/api/auth/register',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
            ],
            '{"email":'
        )->assertStatus(400)
            ->assertJsonPath(
                'error.code',
                'invalid_request'
            );
    }

    public function test_forbidden_errors_use_api_envelope(): void
    {
        Route::get('/api/_test/forbidden', function () {
            abort(403);
        });

        $this->getJson('/api/_test/forbidden')
            ->assertForbidden()
            ->assertExactJson([
                'error' => [
                    'code' => 'forbidden',
                    'message' => 'Access is forbidden.',
                ],
            ]);
    }
}
