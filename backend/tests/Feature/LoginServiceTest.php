<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidCredentials;
use App\Models\User;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\JwtService;
use App\Services\Auth\LoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class LoginServiceTest extends TestCase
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

    private function service(): LoginService
    {
        return app(LoginService::class);
    }

    private function createUser(
        string $email = 'test@example.com'
    ): User {
        return User::factory()->create([
            'email' => $email,
            'password' => self::PASSWORD,
        ]);
    }

    private function assertLoginRejected(
        string $email,
        string $password
    ): void {
        try {
            $this->service()->login($email, $password);
        } catch (InvalidCredentials $exception) {
            $this->assertSame(
                'invalid_credentials',
                $exception->errorCode
            );

            $this->assertSame(
                'The provided credentials are invalid.',
                $exception->getMessage()
            );

            $this->assertDatabaseCount('auth_sessions', 0);
            $this->assertDatabaseCount('auth_refresh_tokens', 0);

            return;
        }

        $this->fail('Expected invalid credentials.');
    }

    public function test_valid_credentials_create_session(): void
    {
        $user = $this->createUser();

        $result = $this->service()->login(
            $user->email,
            self::PASSWORD
        );

        $this->assertTrue($result['user']->is($user));

        $this->assertSame(
            $user->id,
            $result['session']->user_id
        );

        $this->assertSame(900, $result['expires_in']);

        $this->assertDatabaseCount('auth_sessions', 1);
        $this->assertDatabaseCount('auth_refresh_tokens', 1);

        $claims = app(JwtService::class)->validate(
            $result['access_token']
        );

        $this->assertSame(
            $user->id,
            $claims['user_id']
        );

        $this->assertSame(
            $result['session']->id,
            $claims['session_id']
        );

        $this->assertSame(
            hash('sha256', $result['refresh_token']),
            $result['session']
                ->refreshTokens()
                ->sole()
                ->token_hash
        );
    }

    public function test_email_is_normalized_before_login(): void
    {
        $user = $this->createUser();

        $result = $this->service()->login(
            "\u{00A0}TEST@EXAMPLE.COM\u{200B}",
            self::PASSWORD
        );

        $this->assertTrue(
            $result['user']->is($user)
        );
    }

    public function test_administrator_can_log_in(): void
    {
        $user = User::factory()->admin()->create([
            'password' => self::PASSWORD,
        ]);

        $result = $this->service()->login(
            $user->email,
            self::PASSWORD
        );

        $this->assertTrue(
            $result['user']->is($user)
        );

        $this->assertSame(
            UserRole::Admin,
            $result['user']->role
        );
    }

    public function test_incorrect_password_is_rejected(): void
    {
        $user = $this->createUser();

        $this->assertLoginRejected(
            $user->email,
            'incorrect-test-password'
        );
    }

    public function test_unknown_user_is_rejected(): void
    {
        $this->assertLoginRejected(
            'unknown@example.com',
            self::PASSWORD
        );
    }

    public function test_legacy_password_is_upgraded_during_login(): void
    {
        $user = $this->createUser();

        $legacyPassword = 'legacy-pass';

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'password' => Hash::driver('bcrypt')->make(
                    $legacyPassword
                ),
            ]);

        $result = $this->service()->login(
            $user->email,
            $legacyPassword
        );

        $user->refresh();

        $this->assertSame(
            'argon2id',
            password_get_info($user->password)['algoName']
        );

        $this->assertTrue(
            Hash::check($legacyPassword, $user->password)
        );

        $this->assertSame(
            $user->password,
            $result['user']->password
        );

        $this->assertSame(0, $user->auth_version);

        $this->assertDatabaseCount('auth_sessions', 1);
    }

    public function test_multiple_logins_create_independent_sessions(): void
    {
        $user = $this->createUser();

        $first = $this->service()->login(
            $user->email,
            self::PASSWORD
        );

        $second = $this->service()->login(
            $user->email,
            self::PASSWORD
        );

        $this->assertNotSame(
            $first['session']->id,
            $second['session']->id
        );

        $this->assertNotSame(
            $first['access_token'],
            $second['access_token']
        );

        $this->assertNotSame(
            $first['refresh_token'],
            $second['refresh_token']
        );

        $this->assertDatabaseCount('auth_sessions', 2);
        $this->assertDatabaseCount('auth_refresh_tokens', 2);
    }

    public function test_session_rejection_returns_invalid_credentials(): void
    {
        $user = $this->createUser();

        $sessionService = Mockery::mock(
            AuthSessionService::class
        );

        $sessionService->shouldReceive('create')
            ->once()
            ->andThrow(new InvalidAuthSession);

        $this->app->instance(
            AuthSessionService::class,
            $sessionService
        );

        $this->assertLoginRejected(
            $user->email,
            self::PASSWORD
        );
    }
}
