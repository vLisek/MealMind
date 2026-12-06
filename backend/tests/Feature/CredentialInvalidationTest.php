<?php

namespace Tests\Feature;

use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidRefreshToken;
use App\Models\User;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\CredentialInvalidationService;
use App\Services\Auth\LoginService;
use App\Services\Auth\PasswordService;
use App\Services\Auth\RefreshSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class CredentialInvalidationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'secure-test-password';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);
    }

    public function test_invalidation_revokes_all_user_sessions(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $sessions = app(AuthSessionService::class);

        $first = $sessions->create($user);
        $second = $sessions->create($user);
        $other = $sessions->create($otherUser);

        app(CredentialInvalidationService::class)
            ->invalidateAll($user->id, 'password_reset');

        $this->assertSame(
            1,
            $user->refresh()->auth_version
        );

        foreach ([$first, $second] as $issued) {
            $session = $issued['session']->refresh();

            $this->assertNotNull($session->revoked_at);

            $this->assertSame(
                'password_reset',
                $session->revocation_reason
            );

            $this->getJson('/api/auth/me', [
                'Authorization' => 'Bearer '.$issued['access_token'],
            ])->assertUnauthorized()
                ->assertJsonPath('error.code', 'session_revoked');

            try {
                app(RefreshSessionService::class)->refresh(
                    $issued['refresh_token']
                );

                $this->fail('Revoked session was refreshed.');
            } catch (InvalidRefreshToken $exception) {
                $this->assertSame(
                    'session_revoked',
                    $exception->errorCode
                );
            }
        }

        $this->assertNull(
            $other['session']->refresh()->revoked_at
        );

        $this->assertSame(
            0,
            $otherUser->refresh()->auth_version
        );

        $this->assertDatabaseCount(
            'auth_refresh_tokens',
            3
        );

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$other['access_token'],
        ])->assertOk();
    }

    public function test_invalidation_preserves_previous_revocation_reason(): void
    {
        $user = User::factory()->create();

        $issued = app(AuthSessionService::class)->create(
            $user
        );

        $issued['session']->forceFill([
            'revoked_at' => now(),
            'revocation_reason' => 'logout',
        ])->save();

        app(CredentialInvalidationService::class)
            ->invalidateAll($user->id, 'two_factor_enabled');

        $this->assertSame(
            'logout',
            $issued['session']->refresh()->revocation_reason
        );

        $this->assertSame(
            1,
            $user->refresh()->auth_version
        );
    }

    public function test_invalidation_rolls_back_with_outer_transaction(): void
    {
        $user = User::factory()->create();

        $originalHash = $user->password;

        $issued = app(AuthSessionService::class)->create(
            $user
        );

        try {
            DB::transaction(function () use ($user) {
                $lockedUser = User::query()
                    ->whereKey($user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $lockedUser->forceFill([
                    'password' => app(PasswordService::class)
                        ->hash('new-secure-password'),
                ])->save();

                app(CredentialInvalidationService::class)
                    ->invalidateAll(
                        $user->id,
                        'password_reset'
                    );

                throw new RuntimeException(
                    'Simulated outer transaction failure.'
                );
            });

            $this->fail('Transaction should have failed.');
        } catch (RuntimeException $exception) {
            $this->assertSame(
                'Simulated outer transaction failure.',
                $exception->getMessage()
            );
        }

        $user->refresh();

        $this->assertSame(
            $originalHash,
            $user->password
        );

        $this->assertSame(0, $user->auth_version);

        $this->assertNull(
            $issued['session']->refresh()->revoked_at
        );

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertOk();
    }

    public function test_unsupported_invalidation_reason_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->expectException(
            InvalidArgumentException::class
        );

        app(CredentialInvalidationService::class)
            ->invalidateAll($user->id, 'unsupported');
    }

    public function test_password_verification_does_not_issue_session(): void
    {
        $user = User::factory()->create([
            'password' => self::PASSWORD,
        ]);

        $verifiedUser = app(LoginService::class)
            ->verifyCredentials(
                $user->email,
                self::PASSWORD
            );

        $this->assertTrue(
            $user->is($verifiedUser)
        );

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }

    public function test_stale_verified_credentials_cannot_create_session(): void
    {
        $user = User::factory()->create([
            'password' => self::PASSWORD,
        ]);

        $verifiedUser = app(LoginService::class)
            ->verifyCredentials(
                $user->email,
                self::PASSWORD
            );

        app(CredentialInvalidationService::class)
            ->invalidateAll(
                $user->id,
                'two_factor_enabled'
            );

        try {
            app(AuthSessionService::class)->create(
                $verifiedUser
            );

            $this->fail('Stale credentials created a session.');
        } catch (InvalidAuthSession $exception) {
            $this->assertSame(
                'session_revoked',
                $exception->errorCode
            );
        }

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }
}
