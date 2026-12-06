<?php

namespace Tests\Feature;

use App\Models\AuthRefreshToken;
use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class AuthSessionTest extends TestCase
{
    use AssertsDatabaseRejections, RefreshDatabase;

    private function createSession(
        ?User $user = null,
        array $overrides = []
    ): AuthSession {
        $user ??= User::factory()->create();

        $session = new AuthSession;

        $session->forceFill(array_replace([
            'user_id' => $user->id,
            'auth_version' => $user->auth_version,
            'created_at' => now(),
            'expires_at' => now()->addDays(7),
        ], $overrides));

        $session->save();

        return $session->refresh();
    }

    private function createRefreshToken(
        AuthSession $session,
        array $overrides = []
    ): AuthRefreshToken {
        $token = new AuthRefreshToken;

        $token->forceFill(array_replace([
            'session_id' => $session->id,
            'token_hash' => hash('sha256', random_bytes(32)),
            'created_at' => now(),
        ], $overrides));

        $token->save();

        return $token->refresh();
    }

    public function test_session_has_valid_uuid_and_user_relationship(): void
    {
        $user = User::factory()->create();

        $session = $this->createSession($user);

        $this->assertTrue(Str::isUuid($session->id));
        $this->assertTrue($session->user->is($user));
        $this->assertTrue($user->authSessions->contains($session));
        $this->assertSame($user->auth_version, $session->auth_version);
        $this->assertFalse($session->isRevoked());
        $this->assertFalse($session->isExpired());
    }

    public function test_user_can_have_multiple_sessions(): void
    {
        $user = User::factory()->create();

        $first = $this->createSession($user);
        $second = $this->createSession($user);

        $this->assertNotSame($first->id, $second->id);
        $this->assertCount(2, $user->authSessions);
    }

    public function test_session_expires_at_expiration_boundary(): void
    {
        $this->travelTo(now()->startOfSecond());

        $session = $this->createSession();

        $this->travelTo($session->expires_at->subSecond());

        $this->assertFalse($session->isExpired());

        $this->travelTo($session->expires_at);

        $this->assertTrue($session->isExpired());

        $this->travelBack();
    }

    public function test_revoked_session_is_recognized(): void
    {
        $session = $this->createSession();

        $session->forceFill([
            'revoked_at' => now(),
            'revocation_reason' => 'logout',
        ])->save();

        $this->assertTrue($session->refresh()->isRevoked());
    }

    public function test_refresh_token_relationship_and_serialization(): void
    {
        $session = $this->createSession();
        $token = $this->createRefreshToken($session);

        $this->assertTrue($token->session->is($session));
        $this->assertTrue($session->refreshTokens->contains($token));
        $this->assertFalse($token->isUsed());

        $this->assertArrayNotHasKey(
            'token_hash',
            $token->toArray()
        );

        $this->assertStringNotContainsString(
            $token->token_hash,
            $token->toJson()
        );
    }

    public function test_session_cannot_have_two_unused_refresh_tokens(): void
    {
        $session = $this->createSession();

        $this->createRefreshToken($session);

        $this->assertDatabaseRejects(
            fn () => $this->createRefreshToken($session),
            self::SQLSTATE_UNIQUE_VIOLATION
        );
    }

    public function test_used_refresh_token_is_retained_when_new_token_is_created(): void
    {
        $session = $this->createSession();

        $first = $this->createRefreshToken($session);

        $first->forceFill([
            'used_at' => now(),
        ])->save();

        $second = $this->createRefreshToken($session);

        $this->assertTrue($first->refresh()->isUsed());
        $this->assertFalse($second->isUsed());

        $this->assertSame(
            2,
            $session->refreshTokens()->count()
        );

        $this->assertSame(
            1,
            $session->refreshTokens()
                ->whereNull('used_at')
                ->count()
        );
    }

    public function test_refresh_token_hash_must_be_globally_unique(): void
    {
        $firstSession = $this->createSession();
        $secondSession = $this->createSession();

        $first = $this->createRefreshToken($firstSession);

        $this->assertDatabaseRejects(
            fn () => $this->createRefreshToken($secondSession, [
                'token_hash' => $first->token_hash,
            ]),
            self::SQLSTATE_UNIQUE_VIOLATION
        );
    }

    public function test_database_rejects_invalid_refresh_token_hash(): void
    {
        $session = $this->createSession();

        $this->assertDatabaseRejects(
            fn () => $this->createRefreshToken($session, [
                'token_hash' => str_repeat('z', 64),
            ]),
            self::SQLSTATE_CHECK_VIOLATION
        );
    }

    public function test_database_rejects_negative_session_auth_version(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseRejects(
            fn () => $this->createSession($user, [
                'auth_version' => -1,
            ]),
            self::SQLSTATE_CHECK_VIOLATION
        );
    }

    public function test_database_rejects_invalid_session_expiration(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseRejects(
            fn () => $this->createSession($user, [
                'expires_at' => now()->subDay(),
            ]),
            self::SQLSTATE_CHECK_VIOLATION
        );
    }

    public function test_database_rejects_revocation_without_reason(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseRejects(
            fn () => $this->createSession($user, [
                'revoked_at' => now(),
                'revocation_reason' => null,
            ]),
            self::SQLSTATE_CHECK_VIOLATION
        );
    }

    public function test_database_rejects_token_used_before_creation(): void
    {
        $session = $this->createSession();

        $this->assertDatabaseRejects(
            fn () => $this->createRefreshToken($session, [
                'used_at' => now()->subDay(),
            ]),
            self::SQLSTATE_CHECK_VIOLATION
        );
    }

    public function test_database_rejects_session_for_missing_user(): void
    {
        $user = User::factory()->create();

        $user->delete();

        $this->assertDatabaseRejects(
            fn () => $this->createSession($user),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION
        );
    }

    public function test_database_rejects_token_for_missing_session(): void
    {
        $session = $this->createSession();

        $session->delete();

        $this->assertDatabaseRejects(
            fn () => $this->createRefreshToken($session),
            self::SQLSTATE_FOREIGN_KEY_VIOLATION
        );
    }

    public function test_deleting_session_removes_refresh_tokens(): void
    {
        $session = $this->createSession();
        $token = $this->createRefreshToken($session);

        $session->delete();

        $this->assertDatabaseMissing('auth_refresh_tokens', [
            'id' => $token->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $session->user_id,
        ]);
    }

    public function test_deleting_user_removes_sessions_and_refresh_tokens(): void
    {
        $user = User::factory()->create();

        $session = $this->createSession($user);
        $token = $this->createRefreshToken($session);

        $user->delete();

        $this->assertDatabaseMissing('auth_sessions', [
            'id' => $session->id,
        ]);

        $this->assertDatabaseMissing('auth_refresh_tokens', [
            'id' => $token->id,
        ]);
    }

    public function test_security_models_are_protected_from_mass_assignment(): void
    {
        $session = new AuthSession;
        $token = new AuthRefreshToken;

        foreach ([
            'id',
            'user_id',
            'auth_version',
            'created_at',
            'expires_at',
            'last_refreshed_at',
            'revoked_at',
            'revocation_reason',
        ] as $attribute) {
            $this->assertFalse($session->isFillable($attribute));
        }

        foreach ([
            'id',
            'session_id',
            'token_hash',
            'created_at',
            'used_at',
        ] as $attribute) {
            $this->assertFalse($token->isFillable($attribute));
        }
    }
}
