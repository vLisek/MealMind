<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfileApiTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_PASSWORD = 'very-secure-profile-password-123';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);
    }

    private function createUserWithProfile(
        array $userAttributes = [],
        array $profileAttributes = [],
        bool $emptyProfile = true,
    ): User {
        $user = User::factory()->create(array_merge([
            'password' => Hash::make(self::TEST_PASSWORD),
        ], $userAttributes));

        $factory = UserProfile::factory()->for($user);

        if ($emptyProfile) {
            $factory = $factory->empty();
        }

        $factory->create($profileAttributes);

        return $user->refresh();
    }

    private function loginAndGetToken(User $user): string
    {
        $origin = config('cors.allowed_origins.0', 'http://localhost:5173');

        $response = $this->withHeaders([
            'Origin' => $origin,
            'X-MealMind-CSRF' => '1',
        ])->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => self::TEST_PASSWORD,
        ]);

        $response->assertOk();

        return (string) $response->json('data.access_token');
    }

    private function patchRawJson(string $token, string $rawJson): TestResponse
    {
        return $this->call(
            'PATCH',
            '/api/profile',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            ],
            $rawJson,
        );
    }

    public function test_unauthenticated_requests_to_get_and_patch_profile_are_rejected(): void
    {
        $this->getJson('/api/profile')
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');

        $this->patchJson('/api/profile', ['name' => 'Hacker'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_authenticated_user_can_fetch_empty_profile_without_sensitive_fields(): void
    {
        $user = $this->createUserWithProfile(['name' => 'Jan Kowalski', 'email' => 'jan@example.com']);
        $token = $this->loginAndGetToken($user);

        $response = $this->withToken($token)->getJson('/api/profile');

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson([
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => 'Jan Kowalski',
                        'email' => 'jan@example.com',
                        'role' => 'user',
                        'two_factor_enabled' => false,
                    ],
                    'profile' => [
                        'diet_type' => null,
                        'allergies' => [],
                        'intolerances' => [],
                        'food_preferences' => [],
                        'food_restrictions' => [],
                        'nutrition_goal' => null,
                        'daily_calorie_target' => null,
                        'protein_target_g' => null,
                        'carbohydrate_target_g' => null,
                        'fat_target_g' => null,
                    ],
                ],
            ]);

        $userPayload = $response->json('data.user');
        $profilePayload = $response->json('data.profile');

        $this->assertArrayNotHasKey('password', $userPayload);
        $this->assertArrayNotHasKey('remember_token', $userPayload);
        $this->assertArrayNotHasKey('auth_version', $userPayload);
        $this->assertArrayNotHasKey('user_id', $profilePayload);
        $this->assertIsString($profilePayload['created_at']);
        $this->assertIsString($profilePayload['updated_at']);
    }

    public function test_authenticated_user_can_fetch_populated_profile_with_numeric_macros(): void
    {
        $user = $this->createUserWithProfile(
            ['name' => 'Anna Nowak'],
            [
                'diet_type' => 'vegetarian',
                'allergies' => ['peanuts'],
                'intolerances' => ['lactose'],
                'food_preferences' => ['spicy', 'quick'],
                'food_restrictions' => ['alcohol'],
                'nutrition_goal' => 'maintain',
                'daily_calorie_target' => 2200,
                'protein_target_g' => 120,
                'carbohydrate_target_g' => 250.5,
                'fat_target_g' => 75.25,
            ],
            false,
        );
        $token = $this->loginAndGetToken($user);

        $response = $this->withToken($token)->getJson('/api/profile');

        $response->assertOk()
            ->assertJsonPath('data.profile.diet_type', 'vegetarian')
            ->assertJsonPath('data.profile.allergies', ['peanuts'])
            ->assertJsonPath('data.profile.intolerances', ['lactose'])
            ->assertJsonPath('data.profile.food_preferences', ['spicy', 'quick'])
            ->assertJsonPath('data.profile.food_restrictions', ['alcohol'])
            ->assertJsonPath('data.profile.nutrition_goal', 'maintain');

        $this->assertSame(2200, $response->json('data.profile.daily_calorie_target'));
        $this->assertSame(120, $response->json('data.profile.protein_target_g'));
        $this->assertSame(250.5, $response->json('data.profile.carbohydrate_target_g'));
        $this->assertSame(75.25, $response->json('data.profile.fat_target_g'));
    }

    public function test_patch_updates_all_allowed_fields_normalizes_collections_and_persists_in_database(): void
    {
        $user = $this->createUserWithProfile(['name' => 'Stara Nazwa']);
        $token = $this->loginAndGetToken($user);
        $initialAuthVersion = $user->auth_version;

        $response = $this->withToken($token)->patchJson('/api/profile', [
            'name' => '  Nowa Nazwa  ',
            'diet_type' => 'pescatarian',
            'allergies' => [' Peanuts ', 'peanuts', 'SOY'],
            'intolerances' => [' Lactose ', 'FRUCTOSE'],
            'food_preferences' => ['Spicy', 'quick', 'QUICK'],
            'food_restrictions' => ['Alcohol', ' added_sugar '],
            'nutrition_goal' => 'gain_muscle',
            'daily_calorie_target' => 2600,
            'protein_target_g' => 150.5,
            'carbohydrate_target_g' => 300,
            'fat_target_g' => 0,
        ]);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.user.name', 'Nowa Nazwa')
            ->assertJsonPath('data.profile.diet_type', 'pescatarian')
            ->assertJsonPath('data.profile.allergies', ['peanuts', 'soy'])
            ->assertJsonPath('data.profile.intolerances', ['lactose', 'fructose'])
            ->assertJsonPath('data.profile.food_preferences', ['spicy', 'quick'])
            ->assertJsonPath('data.profile.food_restrictions', ['alcohol', 'added_sugar'])
            ->assertJsonPath('data.profile.nutrition_goal', 'gain_muscle')
            ->assertJsonPath('data.profile.daily_calorie_target', 2600);

        $this->assertSame(150.5, $response->json('data.profile.protein_target_g'));
        $this->assertSame(300, $response->json('data.profile.carbohydrate_target_g'));
        $this->assertSame(0, $response->json('data.profile.fat_target_g'));

        $user->refresh();
        $profile = $user->profile()->firstOrFail();

        $this->assertSame('Nowa Nazwa', $user->name);
        $this->assertSame($initialAuthVersion, $user->auth_version);
        $this->assertSame('pescatarian', $profile->diet_type);
        $this->assertSame(['peanuts', 'soy'], $profile->allergies);
        $this->assertSame(2600, $profile->daily_calorie_target);
        $this->assertSame('0.00', $profile->fat_target_g);

        // Existing session remains valid after profile update
        $this->withToken($token)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Nowa Nazwa');
    }

    public function test_patch_preserves_omitted_fields_and_supports_clearing_nullable_fields_and_collections(): void
    {
        $user = $this->createUserWithProfile(
            ['name' => 'Jan Kowalski'],
            [
                'diet_type' => 'vegan',
                'allergies' => ['peanuts', 'soy'],
                'intolerances' => ['lactose'],
                'food_preferences' => ['spicy'],
                'food_restrictions' => ['alcohol'],
                'nutrition_goal' => 'lose_weight',
                'daily_calorie_target' => 1900,
                'protein_target_g' => 110,
                'carbohydrate_target_g' => 180,
                'fat_target_g' => 60,
            ],
            false,
        );
        $token = $this->loginAndGetToken($user);

        // Single field update keeps everything else intact
        $this->withToken($token)
            ->patchJson('/api/profile', ['name' => 'Jan Nowak'])
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Jan Nowak')
            ->assertJsonPath('data.profile.diet_type', 'vegan')
            ->assertJsonPath('data.profile.allergies', ['peanuts', 'soy'])
            ->assertJsonPath('data.profile.daily_calorie_target', 1900);

        // Clear selected nullable fields and collections without touching others
        $clearResponse = $this->withToken($token)->patchJson('/api/profile', [
            'diet_type' => null,
            'allergies' => [],
            'daily_calorie_target' => null,
            'protein_target_g' => null,
            'fat_target_g' => 0,
        ]);

        $clearResponse->assertOk()
            ->assertJsonPath('data.user.name', 'Jan Nowak')
            ->assertJsonPath('data.profile.diet_type', null)
            ->assertJsonPath('data.profile.allergies', [])
            ->assertJsonPath('data.profile.intolerances', ['lactose'])
            ->assertJsonPath('data.profile.nutrition_goal', 'lose_weight')
            ->assertJsonPath('data.profile.daily_calorie_target', null)
            ->assertJsonPath('data.profile.protein_target_g', null)
            ->assertJsonPath('data.profile.carbohydrate_target_g', 180);

        $this->assertSame(0, $clearResponse->json('data.profile.fat_target_g'));

        // Empty JSON object `{}` is a safe no-op returning HTTP 200
        $this->patchRawJson($token, '{}')
            ->assertOk()
            ->assertJsonPath('data.user.name', 'Jan Nowak')
            ->assertJsonPath('data.profile.intolerances', ['lactose']);
    }

    public function test_patch_distinguishes_empty_json_object_from_empty_json_array_for_collections(): void
    {
        $user = $this->createUserWithProfile([], ['allergies' => ['peanuts']], false);
        $token = $this->loginAndGetToken($user);

        $this->patchRawJson($token, '{"allergies":{}}')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => ['allergies']]]);

        $this->assertSame(['peanuts'], $user->profile()->firstOrFail()->allergies);

        $this->patchRawJson($token, '{"allergies":[]}')
            ->assertOk()
            ->assertJsonPath('data.profile.allergies', []);
    }

    #[DataProvider('invalidPayloadProvider')]
    public function test_patch_rejects_invalid_domain_values(string $rawJson, string $expectedErrorField): void
    {
        $user = $this->createUserWithProfile(
            ['name' => 'Original Name'],
            ['diet_type' => 'omnivore', 'daily_calorie_target' => 2000],
            false,
        );
        $token = $this->loginAndGetToken($user);

        $this->patchRawJson($token, $rawJson)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => [$expectedErrorField]]]);

        // Ensure no partial update occurred on validation failure
        $user->refresh();
        $this->assertSame('Original Name', $user->name);
        $this->assertSame('omnivore', $user->profile()->firstOrFail()->diet_type);
        $this->assertSame(2000, $user->profile()->firstOrFail()->daily_calorie_target);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidPayloadProvider(): array
    {
        $tooManyItems = json_encode(['allergies' => array_map(fn (int $i) => "item-{$i}", range(1, 51))], JSON_THROW_ON_ERROR);
        $tooLongItem = json_encode(['allergies' => [str_repeat('a', 65)]], JSON_THROW_ON_ERROR);
        $tooLongName = json_encode(['name' => str_repeat('a', 256)], JSON_THROW_ON_ERROR);

        return [
            'null name' => ['{"name":null}', 'name'],
            'empty name' => ['{"name":""}', 'name'],
            'whitespace only name' => ['{"name":"   \t "}', 'name'],
            'control char in name' => ['{"name":"Jan\nNowak"}', 'name'],
            'name too long' => [$tooLongName, 'name'],
            'invalid diet_type' => ['{"diet_type":"keto"}', 'diet_type'],
            'empty string diet_type' => ['{"diet_type":""}', 'diet_type'],
            'invalid nutrition_goal' => ['{"nutrition_goal":"bulk"}', 'nutrition_goal'],
            'null allergies' => ['{"allergies":null}', 'allergies'],
            'object allergies' => ['{"allergies":{"peanuts":true}}', 'allergies'],
            'non-string collection item' => ['{"food_preferences":[123,null]}', 'food_preferences.0'],
            'empty collection item' => ['{"intolerances":["   "]}', 'intolerances.0'],
            'control char in collection item' => ['{"food_restrictions":["alc\u0007ohol"]}', 'food_restrictions.0'],
            'too many collection items' => [$tooManyItems, 'allergies'],
            'collection item too long' => [$tooLongItem, 'allergies.0'],
            'zero calories' => ['{"daily_calorie_target":0}', 'daily_calorie_target'],
            'negative calories' => ['{"daily_calorie_target":-100}', 'daily_calorie_target'],
            'fractional calories' => ['{"daily_calorie_target":2000.5}', 'daily_calorie_target'],
            'string calories' => ['{"daily_calorie_target":"2000"}', 'daily_calorie_target'],
            'calories above max' => ['{"daily_calorie_target":10001}', 'daily_calorie_target'],
            'negative protein' => ['{"protein_target_g":-1}', 'protein_target_g'],
            'protein above max' => ['{"protein_target_g":1000.01}', 'protein_target_g'],
            'protein too many decimals' => ['{"protein_target_g":120.123}', 'protein_target_g'],
            'string carbs' => ['{"carbohydrate_target_g":"150"}', 'carbohydrate_target_g'],
            'boolean fat' => ['{"fat_target_g":true}', 'fat_target_g'],
        ];
    }

    #[DataProvider('disallowedFieldProvider')]
    public function test_patch_rejects_disallowed_and_unknown_fields_atomically(string $field, mixed $value): void
    {
        $user = $this->createUserWithProfile(['name' => 'Bezpieczny Użytkownik']);
        $token = $this->loginAndGetToken($user);

        $rawJson = json_encode([
            'name' => 'Próba Zmiany',
            $field => $value,
        ], JSON_THROW_ON_ERROR);

        $this->patchRawJson($token, $rawJson)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['details' => [$field]]]);

        $user->refresh();
        $this->assertSame('Bezpieczny Użytkownik', $user->name);
        $this->assertSame(UserRole::User, $user->role);
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function disallowedFieldProvider(): array
    {
        return [
            'id' => ['id', 999],
            'user_id' => ['user_id', 999],
            'user_id null' => ['user_id', null],
            'email' => ['email', 'other@example.com'],
            'password' => ['password', 'new-very-long-password-123'],
            'password_confirmation' => ['password_confirmation', 'new-very-long-password-123'],
            'role admin' => ['role', 'admin'],
            'role null' => ['role', null],
            'auth_version' => ['auth_version', 99],
            'remember_token' => ['remember_token', 'fake-token'],
            'email_verified_at' => ['email_verified_at', '2026-12-13T10:00:00Z'],
            'two_factor_enabled' => ['two_factor_enabled', true],
            'created_at' => ['created_at', '2026-12-13T10:00:00Z'],
            'updated_at' => ['updated_at', '2026-12-13T10:00:00Z'],
            'unknown field' => ['unexpected_field', 'abc'],
        ];
    }

    public function test_profiles_are_strictly_isolated_between_users_including_admins(): void
    {
        $userA = $this->createUserWithProfile(
            ['name' => 'Użytkownik A'],
            ['diet_type' => 'vegan', 'allergies' => ['peanuts']],
            false,
        );
        $admin = $this->createUserWithProfile(
            ['name' => 'Administrator'],
            ['diet_type' => 'omnivore', 'allergies' => ['milk']],
            false,
        );
        $admin->forceFill(['role' => UserRole::Admin])->save();

        $tokenA = $this->loginAndGetToken($userA);
        $tokenAdmin = $this->loginAndGetToken($admin);

        $this->withToken($tokenA)->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.user.id', $userA->id)
            ->assertJsonPath('data.profile.diet_type', 'vegan');

        // Admin cannot access or modify another user's profile via query params or payload
        $this->withToken($tokenAdmin)->getJson('/api/profile?user_id='.$userA->id)
            ->assertOk()
            ->assertJsonPath('data.user.id', $admin->id)
            ->assertJsonPath('data.profile.diet_type', 'omnivore');

        $this->withToken($tokenAdmin)->patchJson('/api/profile', [
            'user_id' => $userA->id,
            'diet_type' => 'vegetarian',
        ])->assertStatus(422);

        $this->assertSame('vegan', $userA->profile()->firstOrFail()->diet_type);
        $this->assertSame('omnivore', $admin->profile()->firstOrFail()->diet_type);
    }

    public function test_profile_endpoints_use_authenticated_api_rate_limit(): void
    {
        config()->set('security.rate_limits.authenticated.attempts', 2);

        $user = $this->createUserWithProfile();
        $token = $this->loginAndGetToken($user);

        $this->withToken($token)->getJson('/api/profile')->assertOk();
        $this->withToken($token)->patchJson('/api/profile', ['diet_type' => 'vegan'])->assertOk();

        $this->withToken($token)->getJson('/api/profile')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertHeader('Retry-After');
    }
}
