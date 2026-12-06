<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/auth/register';

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'secure-test-password',
            'password_confirmation' => 'secure-test-password',
        ], $overrides);
    }

    public function test_user_can_register(): void
    {
        $response = $this->postJson(
            self::ENDPOINT,
            $this->payload()
        );

        $user = User::query()->sole();

        $response->assertCreated()
            ->assertExactJson([
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => 'Test User',
                        'email' => 'test@example.com',
                        'role' => 'user',
                        'two_factor_enabled' => false,
                    ],
                ],
            ]);

        $this->assertSame(UserRole::User, $user->role);
        $this->assertSame(0, $user->auth_version);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->remember_token);

        $this->assertSame(
            'argon2id',
            password_get_info($user->password)['algoName']
        );

        $this->assertTrue(
            Hash::check('secure-test-password', $user->password)
        );

        $this->assertDatabaseCount('users', 1);
    }

    public function test_registration_creates_empty_profile(): void
    {
        $this->postJson(
            self::ENDPOINT,
            $this->payload()
        )->assertCreated();

        $user = User::query()->sole();
        $profile = $user->profile()->sole();

        $this->assertDatabaseCount('user_profiles', 1);

        $this->assertSame([], $profile->allergies);
        $this->assertSame([], $profile->intolerances);
        $this->assertSame([], $profile->food_preferences);
        $this->assertSame([], $profile->food_restrictions);

        $this->assertNull($profile->diet_type);
        $this->assertNull($profile->nutrition_goal);
        $this->assertNull($profile->daily_calorie_target);
        $this->assertNull($profile->protein_target_g);
        $this->assertNull($profile->carbohydrate_target_g);
        $this->assertNull($profile->fat_target_g);
    }

    public function test_registration_does_not_create_session(): void
    {
        $response = $this->postJson(
            self::ENDPOINT,
            $this->payload()
        );

        $response->assertCreated()
            ->assertCookieMissing('mealmind_refresh')
            ->assertJsonMissingPath('data.access_token')
            ->assertJsonMissingPath('data.refresh_token');

        $this->assertGuest();

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }

    public function test_email_is_normalized_before_registration(): void
    {
        $this->postJson(
            self::ENDPOINT,
            $this->payload([
                'email' => "\u{00A0}TEST@EXAMPLE.COM\u{200B}",
            ])
        )->assertCreated()
            ->assertJsonPath(
                'data.user.email',
                'test@example.com'
            );

        $this->assertDatabaseHas('users', [
            'email' => 'test@example.com',
        ]);
    }

    public function test_duplicate_normalized_email_is_rejected(): void
    {
        $this->postJson(
            self::ENDPOINT,
            $this->payload()
        )->assertCreated();

        $this->postJson(
            self::ENDPOINT,
            $this->payload([
                'email' => ' TEST@EXAMPLE.COM ',
            ])
        )->assertUnprocessable()
            ->assertJsonPath(
                'error.code',
                'validation_failed'
            )
            ->assertJsonPath(
                'error.details.email.0',
                'The provided email address cannot be used.'
            );

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_profiles', 1);
    }

    public function test_missing_required_fields_are_rejected(): void
    {
        $this->postJson(self::ENDPOINT, [])
            ->assertUnprocessable()
            ->assertJsonPath(
                'error.code',
                'validation_failed'
            )
            ->assertJsonStructure([
                'error' => [
                    'code',
                    'message',
                    'details' => [
                        'name',
                        'email',
                        'password',
                        'password_confirmation',
                    ],
                ],
            ]);

        $this->assertDatabaseCount('users', 0);
    }

    public static function invalidRegistrationData(): array
    {
        return [
            'invalid email' => [
                ['email' => 'not-an-email'],
                'email',
            ],
            'unsupported unicode email' => [
                ['email' => 'jąn@example.com'],
                'email',
            ],
            'email containing whitespace' => [
                ['email' => 'test user@example.com'],
                'email',
            ],
            'array instead of email' => [
                ['email' => ['test@example.com']],
                'email',
            ],
            'name too long' => [
                ['name' => str_repeat('a', 256)],
                'name',
            ],
            'name contains NUL' => [
                ['name' => "Test\0User"],
                'name',
            ],
            'password too short' => [
                [
                    'password' => str_repeat('a', 14),
                    'password_confirmation' => str_repeat('a', 14),
                ],
                'password',
            ],
            'password containing only spaces' => [
                [
                    'password' => str_repeat(' ', 15),
                    'password_confirmation' => str_repeat(' ', 15),
                ],
                'password',
            ],
            'password containing only non-breaking spaces' => [
                [
                    'password' => str_repeat("\u{00A0}", 15),
                    'password_confirmation' => str_repeat("\u{00A0}", 15),
                ],
                'password',
            ],
            'password containing only mixed unicode whitespace' => [
                [
                    'password' => str_repeat(" \t\u{00A0}\u{2003}\u{3000}", 3),
                    'password_confirmation' => str_repeat(" \t\u{00A0}\u{2003}\u{3000}", 3),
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
            'different password confirmation' => [
                [
                    'password_confirmation' => 'different-test-password',
                ],
                'password',
            ],
            'administrator role' => [
                ['role' => 'admin'],
                'role',
            ],
            'authentication version' => [
                ['auth_version' => 999],
                'auth_version',
            ],
            'verified email' => [
                ['email_verified_at' => '2026-12-01T10:00:00Z'],
                'email_verified_at',
            ],
            'remember token' => [
                ['remember_token' => 'arbitrary-token'],
                'remember_token',
            ],
        ];
    }

    #[DataProvider('invalidRegistrationData')]
    public function test_invalid_registration_data_is_rejected(
        array $overrides,
        string $field
    ): void {
        $response = $this->postJson(
            self::ENDPOINT,
            $this->payload($overrides)
        );

        $response->assertUnprocessable()
            ->assertJsonPath(
                'error.code',
                'validation_failed'
            );

        $this->assertArrayHasKey(
            $field,
            $response->json('error.details')
        );

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_profiles', 0);
    }

    public function test_password_can_have_minimum_allowed_length(): void
    {
        $password = str_repeat('a', 15);

        $this->postJson(
            self::ENDPOINT,
            $this->payload([
                'password' => $password,
                'password_confirmation' => $password,
            ])
        )->assertCreated();

        $this->assertTrue(
            Hash::check($password, User::query()->sole()->password)
        );
    }

    public function test_unicode_password_preserves_spaces(): void
    {
        $password = ' '.str_repeat('ą', 126).' ';

        $this->postJson(
            self::ENDPOINT,
            $this->payload([
                'password' => $password,
                'password_confirmation' => $password,
            ])
        )->assertCreated();

        $hash = User::query()->sole()->password;

        $this->assertTrue(Hash::check($password, $hash));

        $this->assertFalse(
            Hash::check(trim($password), $hash)
        );
    }

    public function test_hash_like_password_is_treated_as_plaintext(): void
    {
        $original = 'original-test-password';

        $hashLikePassword = Hash::driver('bcrypt')->make(
            $original
        );

        $this->postJson(
            self::ENDPOINT,
            $this->payload([
                'password' => $hashLikePassword,
                'password_confirmation' => $hashLikePassword,
            ])
        )->assertCreated();

        $storedHash = User::query()->sole()->password;

        $this->assertNotSame(
            $hashLikePassword,
            $storedHash
        );

        $this->assertTrue(
            Hash::check($hashLikePassword, $storedHash)
        );

        $this->assertFalse(
            Hash::check($original, $storedHash)
        );
    }

    public function test_registration_rejects_credentials_from_query_string(): void
    {
        $payload = [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'secure-test-password',
            'password_confirmation' => 'secure-test-password',
        ];

        $query = http_build_query($payload);

        $this->postJson(
            '/api/auth/register?'.$query,
            []
        )->assertUnprocessable()
            ->assertJsonPath(
                'error.code',
                'validation_failed'
            );

        unset($payload['email']);

        $this->postJson(
            '/api/auth/register?email=test%40example.com',
            $payload
        )->assertUnprocessable()
            ->assertJsonPath(
                'error.code',
                'validation_failed'
            );

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_profiles', 0);
    }

    public function test_profile_creation_failure_rolls_back_user(): void
    {
        UserProfile::creating(function () {
            throw new RuntimeException(
                'Simulated profile creation failure.'
            );
        });

        $this->postJson(
            self::ENDPOINT,
            $this->payload()
        )->assertInternalServerError()
            ->assertJsonPath(
                'error.code',
                'internal_error'
            );

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_profiles', 0);
    }
}
