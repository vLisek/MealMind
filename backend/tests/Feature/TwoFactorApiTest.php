<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

class TwoFactorApiTest extends TestCase
{
    use AuthenticatesWithJwt;
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    private const PASSWORD = 'secure-test-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureJwt();
        $this->freezeTotpTime();
    }

    private function createUser(): User
    {
        return User::factory()->create([
            'email' => 'totp@example.com',
            'password' => self::PASSWORD,
        ]);
    }

    private function csrfHeaders(): array
    {
        return [
            'Origin' => config('cors.allowed_origins')[0],
            'X-MealMind-CSRF' => '1',
        ];
    }

    private function login(User $user): TestResponse
    {
        return $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => self::PASSWORD,
        ], $this->csrfHeaders());
    }

    private function challengeToken(User $user): string
    {
        return $this->login($user)->assertOk()->json('data.challenge_token');
    }

    private function verify(array $payload, bool $csrf = true): TestResponse
    {
        return $this->postJson('/api/auth/2fa/verify', $payload, $csrf ? $this->csrfHeaders() : []);
    }

    private function wrongCode(string $secret): string
    {
        return $this->totpCode($secret) === '000000' ? '111111' : '000000';
    }

    private function assertError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)
            ->assertJsonPath('error.code', $code)
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    // ----- end-to-end flow ---------------------------------------------------

    public function test_full_activation_and_two_step_login_flow(): void
    {
        $user = $this->createUser();
        $headers = $this->bearer($user);

        $setup = $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers);

        $setup->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['data' => ['secret', 'otpauth_uri', 'expires_at']])
            ->assertJsonPath('data.expires_at', '2026-12-07T10:10:15Z');

        $secret = $setup->json('data.secret');
        $this->assertStringStartsWith('otpauth://totp/MealMind%3Atotp%40example.com?', $setup->json('data.otpauth_uri'));

        // A pending setup is not an enabled second factor.
        $this->getJson('/api/auth/me', $headers)->assertJsonPath('data.user.two_factor_enabled', false);

        $confirm = $this->postJson('/api/auth/2fa/confirm', ['code' => $this->totpCode($secret)], $headers);

        $confirm->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(10, 'data.recovery_codes');

        // Activation revoked the session that performed it.
        $this->getJson('/api/auth/me', $headers)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');

        // Password alone no longer grants access.
        $login = $this->login($user);
        $login->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.two_factor_required', true)
            ->assertJsonPath('data.expires_in', 300)
            ->assertJsonMissingPath('data.access_token')
            ->assertJsonMissingPath('data.user')
            ->assertCookieMissing('mealmind_refresh');

        $verify = $this->verify([
            'challenge_token' => $login->json('data.challenge_token'),
            'code' => $this->totpCode($secret, 1),
        ]);

        $verify->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.two_factor_required', false)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.two_factor_enabled', true)
            ->assertJsonMissingPath('data.refresh_token')
            ->assertCookie('mealmind_refresh', null, false);

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$verify->json('data.access_token'),
        ])->assertOk()->assertJsonPath('data.user.two_factor_enabled', true);
    }

    public function test_secrets_and_codes_never_appear_in_standard_responses(): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $codes] = $this->enableTwoFactor($user);

        $responses = [
            $this->getJson('/api/auth/me', $this->bearer($user)),
            $this->login($user),
        ];

        foreach ($responses as $response) {
            $body = $response->getContent();

            $this->assertStringNotContainsString($secret, $body);
            $this->assertStringNotContainsString('otpauth', $body);
            $this->assertStringNotContainsString('code_hash', $body);
            $this->assertStringNotContainsString('token_hash', $body);

            foreach ($codes as $code) {
                $this->assertStringNotContainsString(str_replace('-', '', $code), str_replace('-', '', $body));
            }
        }
    }

    public function test_setup_works_for_an_email_containing_a_colon(): void
    {
        // RFC 5321 quoted local part; accepted by registration.
        $this->postJson('/api/auth/register', [
            'name' => 'Colon',
            'email' => '"a:b"@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertCreated();

        $user = User::query()->where('email', '"a:b"@example.com')->firstOrFail();
        $headers = $this->bearer($user);

        $setup = $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers);

        $setup->assertOk();
        $this->assertStringStartsWith(
            'otpauth://totp/MealMind%3A%22a_b%22%40example.com?',
            $setup->json('data.otpauth_uri')
        );

        $this->postJson('/api/auth/2fa/confirm', ['code' => $this->totpCode($setup->json('data.secret'))], $headers)
            ->assertOk()
            ->assertJsonCount(10, 'data.recovery_codes');
    }

    // ----- verify --------------------------------------------------------------

    public function test_verify_with_recovery_code(): void
    {
        $user = $this->createUser();
        ['recovery_codes' => $codes] = $this->enableTwoFactor($user);

        $this->verify(['challenge_token' => $this->challengeToken($user), 'recovery_code' => strtolower($codes[0])])
            ->assertOk()
            ->assertCookie('mealmind_refresh', null, false);

        $this->assertError(
            $this->verify(['challenge_token' => $this->challengeToken($user), 'recovery_code' => $codes[0]]),
            401,
            'invalid_two_factor_code'
        );
    }

    public function test_verify_errors_do_not_set_a_cookie(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->challengeToken($user);

        $wrong = $this->verify(['challenge_token' => $token, 'code' => $this->wrongCode($secret)]);
        $this->assertError($wrong, 401, 'invalid_two_factor_code');
        $wrong->assertCookieMissing('mealmind_refresh')->assertHeaderMissing('WWW-Authenticate');

        $unknown = $this->verify(['challenge_token' => str_repeat('A', 43), 'code' => '123456']);
        $this->assertError($unknown, 401, 'invalid_challenge');
        $unknown->assertCookieMissing('mealmind_refresh');
    }

    public function test_sixth_attempt_is_rejected_even_with_a_valid_code(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->challengeToken($user);

        for ($i = 1; $i <= 5; $i++) {
            $this->assertError(
                $this->verify(['challenge_token' => $token, 'code' => $this->wrongCode($secret)]),
                401,
                'invalid_two_factor_code'
            );
        }

        $this->assertError(
            $this->verify(['challenge_token' => $token, 'code' => $this->totpCode($secret)]),
            401,
            'invalid_challenge'
        );
    }

    public function test_expired_challenge(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->challengeToken($user);

        $this->travel(5)->minutes();

        $this->assertError(
            $this->verify(['challenge_token' => $token, 'code' => $this->totpCode($secret)]),
            401,
            'challenge_expired'
        );
    }

    public function test_challenge_is_not_an_access_or_refresh_token(): void
    {
        $user = $this->createUser();
        $this->enableTwoFactor($user);
        $token = $this->challengeToken($user);

        $this->getJson('/api/auth/me', ['Authorization' => 'Bearer '.$token])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_token');

        $this->postJson('/api/tasks', ['message' => 'x'], ['Authorization' => 'Bearer '.$token])
            ->assertUnauthorized();

        $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], ['Authorization' => 'Bearer '.$token])
            ->assertUnauthorized();

        $this->call('POST', '/api/auth/refresh', [], ['mealmind_refresh' => $token], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ORIGIN' => config('cors.allowed_origins')[0],
            'HTTP_X_MEALMIND_CSRF' => '1',
        ], '{}')->assertUnauthorized()->assertJsonPath('error.code', 'invalid_refresh_token');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_verify_requires_csrf(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);

        $this->verify(['challenge_token' => $this->challengeToken($user), 'code' => $this->totpCode($secret)], csrf: false)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'csrf_failed');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidVerifyPayloads(): array
    {
        return [
            'missing token' => [['code' => '123456'], 'challenge_token'],
            'token not a string' => [['challenge_token' => 123, 'code' => '123456'], 'challenge_token'],
            'no factor' => [['challenge_token' => 'x'], 'code'],
            'both factors' => [['challenge_token' => 'x', 'code' => '123456', 'recovery_code' => 'ABC'], 'code'],
            'five digits' => [['challenge_token' => 'x', 'code' => '12345'], 'code'],
            'code with space' => [['challenge_token' => 'x', 'code' => '123 456'], 'code'],
            'fullwidth digits' => [['challenge_token' => 'x', 'code' => '１２３４５６'], 'code'],
            'numeric code' => [['challenge_token' => 'x', 'code' => 123456], 'code'],
            'null code' => [['challenge_token' => 'x', 'code' => null, 'recovery_code' => 'ABC'], 'code'],
            'recovery too long' => [['challenge_token' => 'x', 'recovery_code' => str_repeat('A', 65)], 'recovery_code'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidVerifyPayloads')]
    public function test_verify_validation(array $payload, string $field): void
    {
        $this->verify($payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors([$field], 'error.details');
    }

    public function test_input_is_read_only_from_the_json_body(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->challengeToken($user);

        $this->postJson(
            '/api/auth/2fa/verify?'.http_build_query(['challenge_token' => $token, 'code' => $this->totpCode($secret)]),
            [],
            $this->csrfHeaders()
        )->assertStatus(422);
    }

    // ----- management ------------------------------------------------------

    public function test_management_endpoints_require_authentication(): void
    {
        foreach ([
            ['POST', '/api/auth/2fa/setup'],
            ['POST', '/api/auth/2fa/confirm'],
            ['DELETE', '/api/auth/2fa'],
            ['POST', '/api/auth/2fa/recovery-codes'],
        ] as [$method, $uri]) {
            $this->json($method, $uri, [])
                ->assertUnauthorized()
                ->assertJsonPath('error.code', 'unauthenticated')
                ->assertHeader('WWW-Authenticate');
        }
    }

    public function test_management_error_codes(): void
    {
        // More requests than the 5/min budget; limits are tested separately.
        config(['security.rate_limits.two_factor_manage.attempts' => 20]);

        $user = $this->createUser();
        $headers = $this->bearer($user);

        $wrongPassword = $this->postJson('/api/auth/2fa/setup', ['current_password' => 'wrong-password-value'], $headers);
        $this->assertError($wrongPassword, 401, 'invalid_credentials');
        $wrongPassword->assertHeaderMissing('WWW-Authenticate');

        $this->assertError(
            $this->postJson('/api/auth/2fa/confirm', ['code' => '123456'], $headers),
            409,
            'two_factor_setup_expired'
        );

        $this->assertError(
            $this->deleteJson('/api/auth/2fa', ['current_password' => self::PASSWORD, 'code' => '123456'], $headers),
            409,
            'two_factor_not_enabled'
        );

        $this->assertError(
            $this->postJson('/api/auth/2fa/recovery-codes', ['current_password' => self::PASSWORD, 'code' => '123456'], $headers),
            409,
            'two_factor_not_enabled'
        );

        ['secret' => $secret] = $this->enableTwoFactor($user);

        $this->assertError(
            $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers),
            409,
            'two_factor_already_enabled'
        );

        $this->assertError(
            $this->postJson('/api/auth/2fa/confirm', ['code' => $this->totpCode($secret)], $headers),
            409,
            'two_factor_already_enabled'
        );

        $wrongCode = $this->deleteJson('/api/auth/2fa', [
            'current_password' => self::PASSWORD,
            'code' => $this->wrongCode($secret),
        ], $headers);
        $this->assertError($wrongCode, 401, 'invalid_two_factor_code');
        $wrongCode->assertHeaderMissing('WWW-Authenticate');
    }

    public function test_disable_and_regenerate_through_the_api(): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $codes] = $this->enableTwoFactor($user);
        $headers = $this->bearer($user);

        $regenerate = $this->postJson('/api/auth/2fa/recovery-codes', [
            'current_password' => self::PASSWORD,
            'recovery_code' => $codes[0],
        ], $headers);

        $regenerate->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(10, 'data.recovery_codes');

        // Regeneration keeps the session.
        $this->getJson('/api/auth/me', $headers)->assertOk();

        $this->deleteJson('/api/auth/2fa', [
            'current_password' => self::PASSWORD,
            'code' => $this->totpCode($secret),
        ], $headers)->assertOk()->assertJsonPath('data.success', true);

        $this->getJson('/api/auth/me', $headers)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');

        $this->login($user)->assertOk()->assertJsonPath('data.two_factor_required', false);
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, string}>
     */
    public static function invalidManagementPayloads(): array
    {
        return [
            'setup without password' => ['POST', '/api/auth/2fa/setup', [], 'current_password'],
            'setup password too long' => ['POST', '/api/auth/2fa/setup', ['current_password' => str_repeat('a', 129)], 'current_password'],
            'confirm without code' => ['POST', '/api/auth/2fa/confirm', [], 'code'],
            'confirm with recovery code' => ['POST', '/api/auth/2fa/confirm', ['recovery_code' => 'AAAAA'], 'code'],
            'confirm seven digits' => ['POST', '/api/auth/2fa/confirm', ['code' => '1234567'], 'code'],
            'disable without factor' => ['DELETE', '/api/auth/2fa', ['current_password' => 'x'], 'code'],
            'disable both factors' => ['DELETE', '/api/auth/2fa', ['current_password' => 'x', 'code' => '123456', 'recovery_code' => 'A'], 'code'],
            'disable without password' => ['DELETE', '/api/auth/2fa', ['code' => '123456'], 'current_password'],
            'regenerate without password' => ['POST', '/api/auth/2fa/recovery-codes', ['code' => '123456'], 'current_password'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidManagementPayloads')]
    public function test_management_validation(string $method, string $uri, array $payload, string $field): void
    {
        $user = $this->createUser();

        $this->json($method, $uri, $payload, $this->bearer($user))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonValidationErrors([$field], 'error.details');
    }

    // ----- content type and empty second factor -----------------------------

    /**
     * Send a JSON-encoded body with an arbitrary Content-Type.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     */
    private function sendRaw(string $method, string $uri, array $payload, array $headers, string $contentType): TestResponse
    {
        return $this->call(
            $method,
            $uri,
            [],
            [],
            [],
            $this->transformHeadersToServerVars($headers + [
                'Content-Type' => $contentType,
                'Accept' => 'application/json',
            ]),
            json_encode($payload, JSON_THROW_ON_ERROR)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nonJsonContentTypes(): array
    {
        return [
            'text/plain' => ['text/plain'],
            'form' => ['application/x-www-form-urlencoded'],
        ];
    }

    #[DataProvider('nonJsonContentTypes')]
    public function test_management_requests_without_json_content_type_are_rejected(string $contentType): void
    {
        $user = $this->createUser();
        $headers = $this->bearer($user);

        // Setup: a valid body, but not declared as JSON.
        $this->assertError(
            $this->sendRaw('POST', '/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers, $contentType),
            422,
            'validation_failed'
        );
        $this->assertDatabaseCount('user_two_factors', 0);

        // Confirm of a pending setup.
        $secret = $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers)
            ->assertOk()
            ->json('data.secret');

        $this->assertError(
            $this->sendRaw('POST', '/api/auth/2fa/confirm', ['code' => $this->totpCode($secret)], $headers, $contentType),
            422,
            'validation_failed'
        );
        $this->assertDatabaseHas('user_two_factors', ['user_id' => $user->id, 'confirmed_at' => null]);

        // Recovery codes and deactivation of an enabled configuration.
        DB::table('user_two_factors')->delete();
        ['recovery_codes' => $codes] = $this->enableTwoFactor($user);

        foreach ([['POST', '/api/auth/2fa/recovery-codes'], ['DELETE', '/api/auth/2fa']] as [$method, $uri]) {
            $this->assertError(
                $this->sendRaw($method, $uri, ['current_password' => self::PASSWORD, 'recovery_code' => $codes[0]], $headers, $contentType),
                422,
                'validation_failed'
            );
        }

        $this->assertDatabaseCount('user_two_factors', 1);
        $this->assertSame(0, DB::table('two_factor_recovery_codes')->whereNotNull('used_at')->count());
        $this->getJson('/api/auth/me', $headers)->assertOk();
    }

    #[DataProvider('nonJsonContentTypes')]
    public function test_verify_without_json_content_type_is_rejected(string $contentType): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->challengeToken($user);

        // EnsureAuthCsrf requires exactly application/json, so the request
        // is rejected before validation.
        $this->assertError(
            $this->sendRaw('POST', '/api/auth/2fa/verify', [
                'challenge_token' => $token,
                'code' => $this->totpCode($secret),
            ], $this->csrfHeaders(), $contentType),
            403,
            'csrf_failed'
        );

        $this->assertNull($this->lastUsedStep($user));
        $this->assertSame(0, DB::table('auth_challenges')->whereNotNull('consumed_at')->count());
        $this->assertSame(0, DB::table('auth_sessions')->whereNull('revoked_at')->count());
    }

    /**
     * Both second-factor fields sent, one of them an empty string.
     *
     * @return array<string, array{string, bool}>
     */
    public static function emptySecondFactorCases(): array
    {
        return [
            'empty code, JSON' => ['code', true],
            'empty recovery code, JSON' => ['recovery_code', true],
            'empty code, text/plain' => ['code', false],
            'empty recovery code, text/plain' => ['recovery_code', false],
        ];
    }

    #[DataProvider('emptySecondFactorCases')]
    public function test_both_second_factor_fields_with_one_empty_are_rejected(string $emptyField, bool $json): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $codes] = $this->enableTwoFactor($user);
        $headers = $this->bearer($user);

        $factor = [
            'code' => $this->totpCode($secret),
            'recovery_code' => $codes[0],
            $emptyField => '',
        ];

        $send = fn (string $method, string $uri, array $payload, array $requestHeaders) => $json
            ? $this->json($method, $uri, $payload, $requestHeaders)
            : $this->sendRaw($method, $uri, $payload, $requestHeaders, 'text/plain');

        $verify = $send('POST', '/api/auth/2fa/verify', ['challenge_token' => $this->challengeToken($user), ...$factor], $this->csrfHeaders());

        // Without a JSON content type, verify stops at the CSRF check.
        $json
            ? $this->assertError($verify, 422, 'validation_failed')
            : $this->assertError($verify, 403, 'csrf_failed');

        foreach ([
            $send('POST', '/api/auth/2fa/recovery-codes', ['current_password' => self::PASSWORD, ...$factor], $headers),
            $send('DELETE', '/api/auth/2fa', ['current_password' => self::PASSWORD, ...$factor], $headers),
        ] as $response) {
            $this->assertError($response, 422, 'validation_failed');
        }

        // Nothing was consumed and TOTP is still enabled.
        $this->assertNull($this->lastUsedStep($user));
        $this->assertSame(0, DB::table('two_factor_recovery_codes')->whereNotNull('used_at')->count());
        $this->assertSame(0, DB::table('auth_challenges')->whereNotNull('consumed_at')->count());
        $this->assertDatabaseCount('user_two_factors', 1);
    }

    // ----- rate limiting ----------------------------------------------------

    public function test_management_limit_is_shared_by_all_operations_of_a_user(): void
    {
        config(['security.rate_limits.two_factor_manage.attempts' => 3]);

        $user = $this->createUser();
        $headers = $this->bearer($user);
        $otherSessionHeaders = $this->bearer($user);

        $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers)->assertOk();
        $this->postJson('/api/auth/2fa/confirm', ['code' => '12345'], $headers)->assertStatus(422);
        $this->deleteJson('/api/auth/2fa', ['current_password' => self::PASSWORD, 'code' => '123456'], $otherSessionHeaders)->assertStatus(409);

        $limited = $this->postJson('/api/auth/2fa/recovery-codes', ['current_password' => self::PASSWORD, 'code' => '123456'], $headers);
        $limited->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');

        // Another user keeps a separate budget.
        $other = User::factory()->create(['password' => self::PASSWORD]);
        $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $this->bearer($other))->assertOk();
    }

    public function test_verify_limit_covers_all_challenges_of_a_user(): void
    {
        config(['security.rate_limits.two_factor_verify.attempts' => 3]);

        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);

        $this->verify(['challenge_token' => $this->challengeToken($user), 'code' => $this->wrongCode($secret)])->assertUnauthorized();
        $this->verify(['challenge_token' => $this->challengeToken($user), 'code' => $this->wrongCode($secret)])->assertUnauthorized();
        $this->verify(['challenge_token' => $this->challengeToken($user), 'code' => $this->wrongCode($secret)])->assertUnauthorized();

        // A fresh challenge does not reset the user's budget.
        $this->verify(['challenge_token' => $this->challengeToken($user), 'code' => $this->totpCode($secret)])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_unknown_challenges_are_limited_by_ip(): void
    {
        config(['security.rate_limits.two_factor_verify.attempts' => 2]);

        foreach ([1, 2] as $_) {
            $this->verify(['challenge_token' => str_repeat('B', 43), 'code' => '123456'])->assertUnauthorized();
        }

        $this->verify(['challenge_token' => 'not-a-token', 'code' => '123456'])->assertStatus(429);
    }

    public function test_csrf_is_checked_before_the_verify_limiter(): void
    {
        config(['security.rate_limits.two_factor_verify.attempts' => 1]);

        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->challengeToken($user);

        foreach (range(1, 3) as $_) {
            $this->verify(['challenge_token' => $token, 'code' => '123456'], csrf: false)
                ->assertForbidden()
                ->assertJsonPath('error.code', 'csrf_failed');
        }

        // The budget is untouched by the CSRF failures.
        $this->verify(['challenge_token' => $token, 'code' => $this->totpCode($secret)])->assertOk();
    }
}
