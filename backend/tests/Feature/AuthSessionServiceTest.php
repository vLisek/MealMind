<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\Auth\InvalidAuthSession;
use App\Models\User;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\JwtService;
use App\Services\Auth\RefreshTokenService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Mockery;
use Tests\TestCase;

class AuthSessionServiceTest extends TestCase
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

    private function service(): AuthSessionService
    {
        return app(AuthSessionService::class);
    }

    private function assertSessionError(
        string $expectedCode,
        Closure $operation
    ): void {
        try {
            $operation();
        } catch (InvalidAuthSession $exception) {
            $this->assertSame(
                $expectedCode,
                $exception->errorCode
            );

            return;
        }

        $this->fail('Expected an invalid authentication session.');
    }

    public function test_session_and_refresh_token_are_created(): void
    {
        $user = User::factory()->create();

        $issued = $this->service()->create($user);
        $session = $issued['session'];

        $this->assertSame($user->id, $session->user_id);

        $this->assertSame(
            $user->auth_version,
            $session->auth_version
        );

        $this->assertSame(
            now()->addDays(7)->timestamp,
            $session->expires_at->timestamp
        );

        $this->assertSame(900, $issued['expires_in']);

        $this->assertDatabaseCount('auth_sessions', 1);
        $this->assertDatabaseCount('auth_refresh_tokens', 1);

        $storedToken = $session->refreshTokens()->sole();

        $this->assertSame(
            hash('sha256', $issued['refresh_token']),
            $storedToken->token_hash
        );

        $this->assertNotSame(
            $issued['refresh_token'],
            $storedToken->token_hash
        );

        $this->assertNull($storedToken->used_at);

        $claims = app(JwtService::class)->validate(
            $issued['access_token']
        );

        $this->assertSame($session->id, $claims['session_id']);
        $this->assertSame($user->id, $claims['user_id']);
    }

    public function test_multiple_sessions_are_independent(): void
    {
        $user = User::factory()->create();

        $first = $this->service()->create($user);
        $second = $this->service()->create($user);

        $this->assertNotSame(
            $first['session']->id,
            $second['session']->id
        );

        $this->assertNotSame(
            $first['refresh_token'],
            $second['refresh_token']
        );

        $this->assertDatabaseCount('auth_sessions', 2);
        $this->assertDatabaseCount('auth_refresh_tokens', 2);
    }

    public function test_authentication_returns_current_user_role(): void
    {
        $user = User::factory()->create();

        $issued = $this->service()->create($user);

        $user->forceFill([
            'role' => UserRole::Admin,
        ])->save();

        $authenticated = $this->service()->authenticate(
            $issued['access_token']
        );

        $this->assertTrue(
            $authenticated['user']->is($user)
        );

        $this->assertSame(
            UserRole::Admin,
            $authenticated['user']->role
        );

        $this->assertSame(
            $issued['session']->id,
            $authenticated['session']->id
        );
    }

    public function test_session_creation_rejects_stale_auth_version(): void
    {
        $user = User::factory()->create();

        User::query()->whereKey($user->id)->update([
            'auth_version' => 1,
        ]);

        $this->assertSessionError(
            'session_revoked',
            fn () => $this->service()->create($user)
        );

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }

    public function test_session_creation_rejects_stale_password_hash(): void
    {
        $user = User::factory()->create();

        User::query()->whereKey($user->id)->update([
            'password' => Hash::make('new-long-test-password'),
        ]);

        $this->assertSessionError(
            'session_revoked',
            fn () => $this->service()->create($user)
        );

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_revoked_session_cannot_authenticate(): void
    {
        $user = User::factory()->create();

        $issued = $this->service()->create($user);

        $issued['session']->forceFill([
            'revoked_at' => now(),
            'revocation_reason' => 'logout',
        ])->save();

        $this->assertSessionError(
            'session_revoked',
            fn () => $this->service()->authenticate(
                $issued['access_token']
            )
        );
    }

    public function test_changed_auth_version_invalidates_access_token(): void
    {
        $user = User::factory()->create();

        $issued = $this->service()->create($user);

        $user->forceFill([
            'auth_version' => $user->auth_version + 1,
        ])->save();

        $this->assertSessionError(
            'session_revoked',
            fn () => $this->service()->authenticate(
                $issued['access_token']
            )
        );
    }

    public function test_expired_database_session_cannot_authenticate(): void
    {
        $user = User::factory()->create();

        $issued = $this->service()->create($user);

        $issued['session']->forceFill([
            'expires_at' => now()->addSecond(),
        ])->save();

        $this->travel(1)->seconds();

        $this->assertSessionError(
            'session_expired',
            fn () => $this->service()->authenticate(
                $issued['access_token']
            )
        );
    }

    public function test_token_cannot_authenticate_another_users_session(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();

        $issued = $this->service()->create($firstUser);

        $modifiedSession = clone $issued['session'];

        $modifiedSession->forceFill([
            'user_id' => $secondUser->id,
        ]);

        $modifiedToken = app(JwtService::class)->issue(
            $modifiedSession
        );

        $this->assertSessionError(
            'session_revoked',
            fn () => $this->service()->authenticate(
                $modifiedToken['access_token']
            )
        );
    }

    public function test_missing_session_cannot_authenticate(): void
    {
        $user = User::factory()->create();

        $issued = $this->service()->create($user);

        $issued['session']->delete();

        $this->assertSessionError(
            'session_revoked',
            fn () => $this->service()->authenticate(
                $issued['access_token']
            )
        );
    }

    public function test_invalid_session_ttl_is_rejected(): void
    {
        config([
            'security.session.ttl_seconds' => 604801,
        ]);

        $this->expectException(LogicException::class);

        $this->service();
    }

    public function test_failed_token_issuance_rolls_back_session(): void
    {
        $user = User::factory()->create();

        $jwt = Mockery::mock(JwtService::class);

        $jwt->shouldReceive('issue')
            ->once()
            ->andThrow(
                new LogicException('Token issuance failed.')
            );

        $service = new AuthSessionService(
            $jwt,
            new RefreshTokenService
        );

        try {
            $service->create($user);

            $this->fail('Expected token issuance to fail.');
        } catch (LogicException $exception) {
            $this->assertSame(
                'Token issuance failed.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }
}
