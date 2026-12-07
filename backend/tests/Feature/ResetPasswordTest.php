<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\AuthSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/auth/reset-password';

    private const OLD_PASSWORD = 'old-secure-password';

    private const NEW_PASSWORD = 'new-secure-password';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);
    }

    private function createUser(): User
    {
        return User::factory()->create([
            'password' => Hash::make(self::OLD_PASSWORD),
        ]);
    }

    private function createToken(User $user): string
    {
        return Password::broker('users')->createToken($user);
    }

    private function payload(
        User $user,
        string $token,
        array $overrides = []
    ): array {
        return array_replace([
            'email' => $user->email,
            'token' => $token,
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ], $overrides);
    }

    private function csrfHeaders(): array
    {
        return [
            'Origin' => config('cors.allowed_origins')[0],
            'X-MealMind-CSRF' => '1',
        ];
    }

    public function test_user_can_reset_password(): void
    {
        $user = $this->createUser();

        $token = $this->createToken($user);

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $token)
        )->assertOk()
            ->assertExactJson([
                'data' => ['success' => true],
            ]);

        $user->refresh();

        $this->assertTrue(
            Hash::check(self::NEW_PASSWORD, $user->password)
        );

        $this->assertFalse(
            Hash::check(self::OLD_PASSWORD, $user->password)
        );

        $this->assertSame(
            'argon2id',
            password_get_info($user->password)['algoName']
        );

        $this->assertSame(1, $user->auth_version);

        $this->assertDatabaseMissing(
            'password_reset_tokens',
            ['email' => $user->email]
        );
    }

    public function test_reset_does_not_log_in_the_user(): void
    {
        $user = $this->createUser();

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $this->createToken($user))
        )->assertOk()
            ->assertCookieMissing('mealmind_refresh')
            ->assertJsonMissingPath('data.access_token')
            ->assertJsonMissingPath('data.refresh_token');

        $this->assertGuest();

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }

    public function test_reset_token_cannot_be_used_twice(): void
    {
        $user = $this->createUser();

        $token = $this->createToken($user);

        $payload = $this->payload($user, $token);

        $this->postJson(self::ENDPOINT, $payload)
            ->assertOk();

        $this->postJson(self::ENDPOINT, $payload)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_reset_token');

        $this->assertSame(1, $user->refresh()->auth_version);
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = $this->createUser();

        $token = $this->createToken($user);

        $this->travel(31)->minutes();

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $token)
        )->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_reset_token');

        $user->refresh();

        $this->assertSame(0, $user->auth_version);

        $this->assertTrue(
            Hash::check(self::OLD_PASSWORD, $user->password)
        );
    }

    public function test_incorrect_token_is_rejected(): void
    {
        $user = $this->createUser();

        $this->createToken($user);

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, str_repeat('f', 64))
        )->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_reset_token');

        $this->assertSame(0, $user->refresh()->auth_version);

        $this->assertTrue(
            Hash::check(self::OLD_PASSWORD, $user->password)
        );
    }

    public function test_token_cannot_reset_another_users_password(): void
    {
        $owner = $this->createUser();

        $otherUser = $this->createUser();

        $token = $this->createToken($owner);

        $this->postJson(
            self::ENDPOINT,
            $this->payload($otherUser, $token)
        )->assertUnprocessable()
            ->assertJsonPath('error.code', 'invalid_reset_token');

        $this->assertSame(
            0,
            $otherUser->refresh()->auth_version
        );

        $this->assertTrue(
            Password::broker('users')->tokenExists(
                $owner,
                $token
            )
        );
    }

    public function test_unknown_account_and_invalid_token_receive_identical_errors(): void
    {
        $user = $this->createUser();

        $this->createToken($user);

        $token = str_repeat('f', 64);

        $existing = $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $token)
        )->assertUnprocessable();

        $unknown = $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $token, [
                'email' => 'unknown@example.com',
            ])
        )->assertUnprocessable();

        $this->assertSame(
            $existing->getContent(),
            $unknown->getContent()
        );

        $unknown->assertJsonPath(
            'error.code',
            'invalid_reset_token'
        );
    }

    public function test_email_is_normalized_before_reset(): void
    {
        $user = $this->createUser();

        $this->postJson(
            self::ENDPOINT,
            $this->payload(
                $user,
                $this->createToken($user),
                [
                    'email' => ' '.strtoupper($user->email).' ',
                ]
            )
        )->assertOk();

        $this->assertSame(1, $user->refresh()->auth_version);
    }

    public function test_old_password_no_longer_allows_login(): void
    {
        $user = $this->createUser();

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $this->createToken($user))
        )->assertOk();

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => self::OLD_PASSWORD,
        ], $this->csrfHeaders())
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_credentials');

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => self::NEW_PASSWORD,
        ], $this->csrfHeaders())
            ->assertOk()
            ->assertJsonPath('data.two_factor_required', false)
            ->assertJsonStructure([
                'data' => ['access_token'],
            ]);
    }

    public function test_reset_revokes_all_existing_sessions(): void
    {
        $user = $this->createUser();

        $service = app(AuthSessionService::class);

        $first = $service->create($user);
        $second = $service->create($user);

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $this->createToken($user))
        )->assertOk();

        $this->assertSame(1, $user->refresh()->auth_version);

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
        }

        $this->assertDatabaseCount('auth_sessions', 2);
        $this->assertDatabaseCount('auth_refresh_tokens', 2);
    }

    public function test_previous_refresh_token_cannot_restore_session(): void
    {
        $user = $this->createUser();

        $issued = app(AuthSessionService::class)->create($user);

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $this->createToken($user))
        )->assertOk();

        $this->call(
            'POST',
            '/api/auth/refresh',
            [],
            [
                'mealmind_refresh' => $issued['refresh_token'],
            ],
            [],
            [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ORIGIN' => config('cors.allowed_origins')[0],
                'HTTP_X_MEALMIND_CSRF' => '1',
            ],
            '{}'
        )->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');
    }

    public static function invalidResetData(): array
    {
        return [
            'invalid email' => [
                ['email' => 'invalid-email'],
                'email',
            ],
            'malformed token' => [
                ['token' => 'invalid-token'],
                'token',
            ],
            'missing token' => [
                ['token' => null],
                'token',
            ],
            'password too short' => [
                [
                    'password' => str_repeat('a', 14),
                    'password_confirmation' => str_repeat('a', 14),
                ],
                'password',
            ],
            'password too long' => [
                [
                    'password' => str_repeat('a', 129),
                    'password_confirmation' => str_repeat('a', 129),
                ],
                'password',
            ],
            'whitespace-only password' => [
                [
                    'password' => str_repeat(' ', 15),
                    'password_confirmation' => str_repeat(' ', 15),
                ],
                'password',
            ],
            'unicode whitespace-only password' => [
                [
                    'password' => str_repeat("\u{00A0}", 15),
                    'password_confirmation' => str_repeat("\u{00A0}", 15),
                ],
                'password',
            ],
            'password confirmation mismatch' => [
                [
                    'password_confirmation' => 'different-secure-password',
                ],
                'password',
            ],
        ];
    }

    #[DataProvider('invalidResetData')]
    public function test_invalid_reset_data_is_rejected(
        array $overrides,
        string $field
    ): void {
        $user = $this->createUser();

        $token = $this->createToken($user);

        $this->postJson(
            self::ENDPOINT,
            $this->payload($user, $token, $overrides)
        )->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure([
                'error' => [
                    'details' => [$field],
                ],
            ]);

        $this->assertSame(0, $user->refresh()->auth_version);

        $this->assertTrue(
            Password::broker('users')->tokenExists(
                $user,
                $token
            )
        );
    }

    public function test_reset_credentials_from_query_string_are_not_accepted(): void
    {
        $user = $this->createUser();

        $token = $this->createToken($user);

        $query = http_build_query(
            $this->payload($user, $token)
        );

        $this->postJson(
            self::ENDPOINT.'?'.$query,
            []
        )->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');

        $this->assertSame(0, $user->refresh()->auth_version);

        $this->assertTrue(
            Password::broker('users')->tokenExists(
                $user,
                $token
            )
        );
    }
}
