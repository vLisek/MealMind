<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\JwtService;
use App\Services\Auth\RefreshTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use LogicException;
use Mockery;
use Tests\TestCase;

class RefreshSessionApiTest extends TestCase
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

        $this->travelTo(now()->startOfSecond());
    }

    private function issueSession(?User $user = null): array
    {
        $user ??= User::factory()->create();

        return app(AuthSessionService::class)->create($user);
    }

    private function sendCookieAuthRequest(
        string $action,
        ?string $token = null,
        bool $csrf = true
    ): TestResponse {
        $cookies = $token === null
            ? []
            : ['mealmind_refresh' => $token];

        $headers = [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => config('cors.allowed_origins')[0],
        ];

        if ($csrf) {
            $headers['HTTP_X_MEALMIND_CSRF'] = '1';
        }

        return $this->call(
            'POST',
            '/api/auth/'.$action,
            [],
            $cookies,
            [],
            $headers,
            '{}'
        );
    }

    public function test_refresh_rotates_token_without_extending_session(): void
    {
        $issued = $this->issueSession();

        $session = $issued['session'];
        $originalExpiry = $session->expires_at->timestamp;

        $this->travel(5)->minutes();

        $response = $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        );

        $response->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 900)
            ->assertJsonMissingPath('data.refresh_token');

        $newToken = $response->headers
            ->getCookies()[0]
            ->getValue();

        $this->assertNotSame(
            $issued['refresh_token'],
            $newToken
        );

        $this->assertDatabaseCount('auth_sessions', 1);
        $this->assertDatabaseCount('auth_refresh_tokens', 2);

        $oldToken = $session->refreshTokens()
            ->where(
                'token_hash',
                hash('sha256', $issued['refresh_token'])
            )->sole();

        $this->assertNotNull($oldToken->used_at);

        $activeToken = $session->refreshTokens()
            ->whereNull('used_at')
            ->sole();

        $this->assertSame(
            hash('sha256', $newToken),
            $activeToken->token_hash
        );

        $session->refresh();

        $this->assertSame(
            $originalExpiry,
            $session->expires_at->timestamp
        );

        $this->assertNotNull($session->last_refreshed_at);

        $this->assertSame(
            $originalExpiry,
            $response->headers->getCookies()[0]->getExpiresTime()
        );

        $this->assertStringNotContainsString(
            $newToken,
            $response->getContent()
        );

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$response->json('data.access_token'),
        ])->assertOk();
    }

    public function test_replay_revokes_only_affected_session(): void
    {
        $user = User::factory()->create();

        $issued = $this->issueSession($user);
        $other = $this->issueSession($user);

        $rotated = $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        )->assertOk();

        $newToken = $rotated->headers->getCookies()[0]->getValue();

        $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'refresh_token_reused');

        $session = $issued['session']->refresh();

        $this->assertNotNull($session->revoked_at);

        $this->assertSame(
            'refresh_token_reused',
            $session->revocation_reason
        );

        $this->assertNull($other['session']->refresh()->revoked_at);

        $this->sendCookieAuthRequest(
            'refresh',
            $newToken
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$rotated->json('data.access_token'),
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$other['access_token'],
        ])->assertOk();
    }

    public function test_missing_refresh_cookie_is_rejected(): void
    {
        $this->sendCookieAuthRequest('refresh')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_refresh_token');
    }

    public function test_malformed_refresh_cookie_is_rejected(): void
    {
        $this->sendCookieAuthRequest(
            'refresh',
            'invalid-token'
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_refresh_token');
    }

    public function test_unknown_refresh_cookie_is_rejected(): void
    {
        $token = app(RefreshTokenService::class)->generate();

        $this->sendCookieAuthRequest(
            'refresh',
            $token
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_refresh_token');
    }

    public function test_expired_session_cannot_be_refreshed(): void
    {
        $issued = $this->issueSession();

        $this->travel(7)->days();

        $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_expired');

        $this->assertDatabaseCount('auth_refresh_tokens', 1);
    }

    public function test_changed_auth_version_prevents_refresh(): void
    {
        $user = User::factory()->create();

        $issued = $this->issueSession($user);

        $user->forceFill([
            'auth_version' => $user->auth_version + 1,
        ])->save();

        $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');
    }

    public function test_refresh_token_cannot_outlive_session(): void
    {
        $issued = $this->issueSession();

        $issued['session']->forceFill([
            'expires_at' => now()->addSeconds(30),
        ])->save();

        $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        )->assertOk()
            ->assertJsonPath('data.expires_in', 30);
    }

    public function test_logout_revokes_session_and_clears_cookie(): void
    {
        $issued = $this->issueSession();

        $response = $this->sendCookieAuthRequest(
            'logout',
            $issued['refresh_token']
        );

        $response->assertOk()
            ->assertExactJson([
                'data' => ['success' => true],
            ]);

        $session = $issued['session']->refresh();

        $this->assertNotNull($session->revoked_at);
        $this->assertSame('logout', $session->revocation_reason);

        $cookie = $response->headers->getCookies()[0];

        $this->assertSame('mealmind_refresh', $cookie->getName());
        $this->assertSame('/api/auth', $cookie->getPath());
        $this->assertSame(0, $cookie->getMaxAge());

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');

        $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');
    }

    public function test_logout_works_after_access_token_expiration(): void
    {
        $issued = $this->issueSession();

        $this->travel(16)->minutes();

        $this->sendCookieAuthRequest(
            'logout',
            $issued['refresh_token']
        )->assertOk();

        $this->assertNotNull(
            $issued['session']->refresh()->revoked_at
        );
    }

    public function test_logout_is_idempotent(): void
    {
        $issued = $this->issueSession();

        foreach ([
            $issued['refresh_token'],
            $issued['refresh_token'],
            null,
            'invalid-token',
            app(RefreshTokenService::class)->generate(),
        ] as $token) {
            $this->sendCookieAuthRequest(
                'logout',
                $token
            )->assertOk()
                ->assertExactJson([
                    'data' => ['success' => true],
                ]);
        }
    }

    public function test_refresh_and_logout_require_csrf(): void
    {
        $issued = $this->issueSession();

        foreach (['refresh', 'logout'] as $action) {
            $this->sendCookieAuthRequest(
                $action,
                $issued['refresh_token'],
                false
            )->assertForbidden()
                ->assertJsonPath('error.code', 'csrf_failed');
        }

        $this->assertNull(
            $issued['session']->refresh()->revoked_at
        );

        $this->assertDatabaseCount('auth_refresh_tokens', 1);

        $this->assertNull(
            $issued['session']->refreshTokens()->sole()->used_at
        );
    }

    public function test_failed_rotation_rolls_back_all_changes(): void
    {
        $issued = $this->issueSession();

        $jwt = Mockery::mock(JwtService::class);

        $jwt->shouldReceive('issue')
            ->once()
            ->andThrow(
                new LogicException('Simulated rotation failure.')
            );

        $this->app->instance(JwtService::class, $jwt);

        $this->sendCookieAuthRequest(
            'refresh',
            $issued['refresh_token']
        )->assertInternalServerError()
            ->assertJsonPath('error.code', 'internal_error');

        $this->assertDatabaseCount('auth_refresh_tokens', 1);

        $session = $issued['session']->refresh();

        $this->assertNull($session->last_refreshed_at);
        $this->assertNull($session->revoked_at);
        $this->assertNull($session->refreshTokens()->sole()->used_at);
    }
}
