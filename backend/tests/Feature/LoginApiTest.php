<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginApiTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/auth/login';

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

    private function csrfHeaders(): array
    {
        return [
            'Origin' => config('cors.allowed_origins')[0],
            'X-MealMind-CSRF' => '1',
        ];
    }

    private function loginPayload(): array
    {
        return [
            'email' => 'test@example.com',
            'password' => self::PASSWORD,
        ];
    }

    private function createLoginUser(): User
    {
        return User::factory()->create(
            $this->loginPayload()
        );
    }

    public function test_login_returns_access_token_and_refresh_cookie(): void
    {
        $user = $this->createLoginUser();

        $response = $this->postJson(
            self::ENDPOINT,
            $this->loginPayload(),
            $this->csrfHeaders()
        );

        $response->assertOk()
            ->assertJsonPath('data.two_factor_required', false)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_in', 900)
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', 'user')
            ->assertJsonMissingPath('data.refresh_token')
            ->assertJsonMissingPath('data.user.password')
            ->assertCookie('mealmind_refresh', null, false);

        $claims = app(JwtService::class)->validate(
            $response->json('data.access_token')
        );

        $this->assertSame(
            $user->id,
            $claims['user_id']
        );

        $session = $user->authSessions()->sole();

        $cookies = $response->headers->getCookies();

        $this->assertCount(1, $cookies);

        $cookie = $cookies[0];

        $this->assertSame(
            'mealmind_refresh',
            $cookie->getName()
        );

        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertSame('/api/auth', $cookie->getPath());
        $this->assertNull($cookie->getDomain());

        $this->assertSame(
            $session->expires_at->getTimestamp(),
            $cookie->getExpiresTime()
        );

        $this->assertSame(
            hash('sha256', $cookie->getValue()),
            $session->refreshTokens()->sole()->token_hash
        );

        $this->assertStringNotContainsString(
            $cookie->getValue(),
            $response->getContent()
        );

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control')
        );
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        $this->createLoginUser();

        $payload = $this->loginPayload();
        $payload['password'] = 'incorrect-password';

        $this->postJson(
            self::ENDPOINT,
            $payload,
            $this->csrfHeaders()
        )->assertUnauthorized()
            ->assertExactJson([
                'error' => [
                    'code' => 'invalid_credentials',
                    'message' => 'The provided credentials are invalid.',
                ],
            ])
            ->assertCookieMissing('mealmind_refresh');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_login_without_csrf_header_is_rejected(): void
    {
        $this->createLoginUser();

        $this->postJson(
            self::ENDPOINT,
            $this->loginPayload(),
            [
                'Origin' => config('cors.allowed_origins')[0],
            ]
        )->assertForbidden()
            ->assertJsonPath('error.code', 'csrf_failed')
            ->assertCookieMissing('mealmind_refresh');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_login_from_untrusted_origin_is_rejected(): void
    {
        $this->createLoginUser();

        $this->postJson(
            self::ENDPOINT,
            $this->loginPayload(),
            [
                'Origin' => 'https://untrusted.example',
                'X-MealMind-CSRF' => '1',
            ]
        )->assertForbidden()
            ->assertJsonPath('error.code', 'csrf_failed')
            ->assertCookieMissing('mealmind_refresh');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_registered_user_can_log_in_with_unicode_password(): void
    {
        $password = ' '.str_repeat('ą', 126).' ';

        $this->postJson('/api/auth/register', [
            'name' => 'Test User',
            'email' => 'TEST@EXAMPLE.COM',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertCreated();

        $this->postJson(
            self::ENDPOINT,
            [
                'email' => 'test@example.com',
                'password' => $password,
            ],
            $this->csrfHeaders()
        )->assertOk()
            ->assertJsonPath('data.user.email', 'test@example.com')
            ->assertCookie('mealmind_refresh', null, false);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_profiles', 1);
        $this->assertDatabaseCount('auth_sessions', 1);
        $this->assertDatabaseCount('auth_refresh_tokens', 1);
    }

    public function test_unknown_account_and_wrong_password_return_same_error(): void
    {
        $this->createLoginUser();

        $wrongPassword = $this->postJson(
            self::ENDPOINT,
            [
                'email' => 'test@example.com',
                'password' => 'incorrect-password',
            ],
            $this->csrfHeaders()
        );

        $unknownAccount = $this->postJson(
            self::ENDPOINT,
            [
                'email' => 'unknown@example.com',
                'password' => 'incorrect-password',
            ],
            $this->csrfHeaders()
        );

        $wrongPassword->assertUnauthorized()
            ->assertCookieMissing('mealmind_refresh');

        $unknownAccount->assertUnauthorized()
            ->assertExactJson($wrongPassword->json())
            ->assertCookieMissing('mealmind_refresh');

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }

    public function test_login_without_origin_is_rejected(): void
    {
        $this->createLoginUser();

        $this->postJson(
            self::ENDPOINT,
            $this->loginPayload(),
            ['X-MealMind-CSRF' => '1']
        )->assertForbidden()
            ->assertJsonPath('error.code', 'csrf_failed')
            ->assertCookieMissing('mealmind_refresh');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_login_with_null_origin_is_rejected(): void
    {
        $this->createLoginUser();

        $this->postJson(
            self::ENDPOINT,
            $this->loginPayload(),
            [
                'Origin' => 'null',
                'X-MealMind-CSRF' => '1',
            ]
        )->assertForbidden()
            ->assertJsonPath('error.code', 'csrf_failed');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_login_with_incorrect_csrf_header_is_rejected(): void
    {
        $this->createLoginUser();

        $this->postJson(
            self::ENDPOINT,
            $this->loginPayload(),
            [
                'Origin' => config('cors.allowed_origins')[0],
                'X-MealMind-CSRF' => '0',
            ]
        )->assertForbidden()
            ->assertJsonPath('error.code', 'csrf_failed');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_login_with_form_encoded_body_is_rejected(): void
    {
        $this->createLoginUser();

        $this->post(
            self::ENDPOINT,
            $this->loginPayload(),
            array_merge($this->csrfHeaders(), [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ])
        )->assertForbidden()
            ->assertJsonPath('error.code', 'csrf_failed');

        $this->assertDatabaseCount('auth_sessions', 0);
    }

    public function test_login_does_not_accept_credentials_from_query_string(): void
    {
        $this->createLoginUser();

        $query = http_build_query($this->loginPayload());

        $this->postJson(
            self::ENDPOINT.'?'.$query,
            [],
            $this->csrfHeaders()
        )->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');

        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertDatabaseCount('auth_refresh_tokens', 0);
    }

    public function test_login_accepts_short_legacy_password(): void
    {
        $user = $this->createLoginUser();

        $legacyPassword = 'legacy-pass';

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'password' => Hash::driver('bcrypt')->make(
                    $legacyPassword
                ),
            ]);

        $this->postJson(
            self::ENDPOINT,
            [
                'email' => $user->email,
                'password' => $legacyPassword,
            ],
            $this->csrfHeaders()
        )->assertOk();

        $this->assertSame(
            'argon2id',
            password_get_info($user->refresh()->password)['algoName']
        );

        $this->assertDatabaseCount('auth_sessions', 1);
    }

    public function test_login_cors_preflight_allows_required_headers(): void
    {
        $origin = config('cors.allowed_origins')[0];

        $response = $this->call(
            'OPTIONS',
            self::ENDPOINT,
            [],
            [],
            [],
            [
                'HTTP_ORIGIN' => $origin,
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'Content-Type, X-MealMind-CSRF, Authorization',
            ]
        );

        $response->assertNoContent()
            ->assertHeader(
                'Access-Control-Allow-Origin',
                $origin
            )
            ->assertHeader(
                'Access-Control-Allow-Credentials',
                'true'
            );

        $allowedHeaders = strtolower(
            $response->headers->get(
                'Access-Control-Allow-Headers',
                ''
            )
        );

        $this->assertStringContainsString(
            'content-type',
            $allowedHeaders
        );

        $this->assertStringContainsString(
            'x-mealmind-csrf',
            $allowedHeaders
        );

        $this->assertStringContainsString(
            'authorization',
            $allowedHeaders
        );
    }

    public function test_login_with_missing_credentials_returns_422(): void
    {
        $this->postJson(
            self::ENDPOINT,
            [],
            $this->csrfHeaders()
        )->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');

        $this->assertDatabaseCount('auth_sessions', 0);
    }
}
