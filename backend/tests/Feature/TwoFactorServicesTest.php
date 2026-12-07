<?php

namespace Tests\Feature;

use App\Exceptions\Auth\InvalidAuthSession;
use App\Exceptions\Auth\InvalidChallenge;
use App\Exceptions\Auth\InvalidCredentials;
use App\Exceptions\Auth\InvalidTwoFactorCode;
use App\Exceptions\Auth\TwoFactorStateConflict;
use App\Models\AuthChallenge;
use App\Models\AuthSession;
use App\Models\User;
use App\Models\UserTwoFactor;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\CredentialInvalidationService;
use App\Services\Auth\LoginService;
use App\Services\Auth\ResetPasswordService;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorChallengeService;
use App\Services\Auth\TwoFactorManagementService;
use Closure;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Mockery;
use RuntimeException;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

class TwoFactorServicesTest extends TestCase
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
        return User::factory()->create(['password' => self::PASSWORD]);
    }

    private function login(User $user): array
    {
        return app(LoginService::class)->login($user->email, self::PASSWORD);
    }

    private function challenges(): TwoFactorChallengeService
    {
        return app(TwoFactorChallengeService::class);
    }

    private function management(): TwoFactorManagementService
    {
        return app(TwoFactorManagementService::class);
    }

    private function authSession(User $user): AuthSession
    {
        return app(AuthSessionService::class)->create($user)['session'];
    }

    private function assertThrowsCode(string $class, string $errorCode, Closure $operation): void
    {
        try {
            $operation();
        } catch (\Throwable $exception) {
            $this->assertInstanceOf($class, $exception, $exception->getMessage());
            $this->assertSame($errorCode, $exception->errorCode);

            return;
        }

        $this->fail("Expected {$class} ({$errorCode}).");
    }

    private function attempts(string $token): int
    {
        return (int) AuthChallenge::query()->where('token_hash', hash('sha256', $token))->value('attempts');
    }

    // ----- login -----------------------------------------------------------

    public function test_login_without_totp_issues_a_session(): void
    {
        $user = $this->createUser();

        $result = $this->login($user);

        $this->assertFalse($result['two_factor_required']);
        $this->assertArrayHasKey('access_token', $result);
        $this->assertDatabaseCount('auth_sessions', 1);
        $this->assertDatabaseCount('auth_challenges', 0);
    }

    public function test_login_with_pending_setup_does_not_require_totp(): void
    {
        $user = $this->createUser();
        $this->management()->setup($user, $this->authSession($user), self::PASSWORD);

        $this->assertFalse($this->login($user)['two_factor_required']);
    }

    public function test_login_with_totp_issues_only_a_challenge(): void
    {
        $user = $this->createUser();
        $this->enableTwoFactor($user);

        $result = $this->login($user);

        $this->assertTrue($result['two_factor_required']);
        $this->assertSame(300, $result['expires_in']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/D', $result['challenge_token']);
        $this->assertArrayNotHasKey('access_token', $result);
        $this->assertArrayNotHasKey('refresh_token', $result);
        $this->assertDatabaseCount('auth_sessions', 0);

        $challenge = AuthChallenge::query()->sole();
        $this->assertSame(hash('sha256', $result['challenge_token']), $challenge->token_hash);
        $this->assertSame($user->auth_version, $challenge->auth_version);
        $this->assertSame(0, $challenge->attempts);
        $this->assertSame(300, (int) $challenge->created_at->diffInSeconds($challenge->expires_at));
    }

    // ----- challenge verification -----------------------------------------

    public function test_valid_totp_code_completes_the_login(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        $result = $this->challenges()->verify($token, $this->totpCode($secret), null);

        $this->assertTrue($result['user']->is($user));
        $this->assertArrayHasKey('access_token', $result);
        $this->assertArrayHasKey('refresh_token', $result);
        $this->assertDatabaseCount('auth_sessions', 1);
        $this->assertNotNull(AuthChallenge::query()->sole()->consumed_at);
        $this->assertSame(app(TotpService::class)->currentStep(), $this->lastUsedStep($user));
    }

    public function test_challenge_cannot_be_used_twice(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        $this->challenges()->verify($token, $this->totpCode($secret), null);

        $this->assertThrowsCode(InvalidChallenge::class, 'invalid_challenge',
            fn () => $this->challenges()->verify($token, $this->totpCode($secret, 1), null));
        $this->assertDatabaseCount('auth_sessions', 1);
    }

    public function test_accepted_code_cannot_be_reused_with_another_challenge(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $code = $this->totpCode($secret);

        $this->challenges()->verify($this->login($user)['challenge_token'], $code, null);

        $second = $this->login($user)['challenge_token'];
        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->challenges()->verify($second, $code, null));
        $this->assertSame(1, $this->attempts($second));
    }

    public function test_failed_attempts_are_persisted_and_the_sixth_attempt_is_rejected(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];
        $wrong = $this->totpCode($secret) === '000000' ? '111111' : '000000';

        for ($attempt = 1; $attempt <= AuthChallenge::MAX_ATTEMPTS; $attempt++) {
            $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
                fn () => $this->challenges()->verify($token, $wrong, null));

            // Committed although the call ended with an exception.
            $this->assertSame($attempt, $this->attempts($token));
        }

        $this->assertThrowsCode(InvalidChallenge::class, 'invalid_challenge',
            fn () => $this->challenges()->verify($token, $this->totpCode($secret), null));
        $this->assertSame(AuthChallenge::MAX_ATTEMPTS, $this->attempts($token));
        $this->assertDatabaseCount('auth_sessions', 0);
        $this->assertNull($this->lastUsedStep($user));
    }

    public function test_expired_challenge_is_rejected_as_expired(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        $this->travel(300)->seconds();

        $this->assertThrowsCode(InvalidChallenge::class, 'challenge_expired',
            fn () => $this->challenges()->verify($token, $this->totpCode($secret), null));
        $this->assertSame(0, $this->attempts($token));
    }

    public function test_expired_and_otherwise_invalid_challenge_is_invalid(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        AuthChallenge::query()->update(['attempts' => AuthChallenge::MAX_ATTEMPTS]);
        $this->travel(301)->seconds();

        $this->assertThrowsCode(InvalidChallenge::class, 'invalid_challenge',
            fn () => $this->challenges()->verify($token, $this->totpCode($secret), null));
    }

    public function test_challenge_is_invalidated_by_an_auth_version_change(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        app(CredentialInvalidationService::class)->invalidateAll($user->id, 'password_reset');

        $this->assertThrowsCode(InvalidChallenge::class, 'invalid_challenge',
            fn () => $this->challenges()->verify($token, $this->totpCode($secret), null));
    }

    public function test_unknown_or_malformed_challenge_is_invalid(): void
    {
        foreach (['', 'abc', str_repeat('A', 43), str_repeat('A', 44)] as $token) {
            $this->assertThrowsCode(InvalidChallenge::class, 'invalid_challenge',
                fn () => $this->challenges()->verify($token, '123456', null));
        }
    }

    public function test_challenge_is_invalid_after_totp_was_disabled(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        UserTwoFactor::query()->whereKey($user->id)->delete();

        $this->assertThrowsCode(InvalidChallenge::class, 'invalid_challenge',
            fn () => $this->challenges()->verify($token, $this->totpCode($secret), null));
    }

    public function test_recovery_code_completes_the_login_once(): void
    {
        $user = $this->createUser();
        ['recovery_codes' => $codes] = $this->enableTwoFactor($user);

        $result = $this->challenges()->verify($this->login($user)['challenge_token'], null, strtolower($codes[0]));
        $this->assertArrayHasKey('access_token', $result);

        $second = $this->login($user)['challenge_token'];
        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->challenges()->verify($second, null, $codes[0]));

        // TOTP stays enabled after a recovery login.
        $this->assertTrue(UserTwoFactor::findOrFail($user->id)->isConfirmed());
    }

    public function test_session_creation_failure_rolls_back_challenge_and_code_use(): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $codes] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        $sessions = Mockery::mock(AuthSessionService::class);
        $sessions->shouldReceive('create')->twice()->andThrow(new RuntimeException('session store failed'));
        $this->app->instance(AuthSessionService::class, $sessions);

        foreach ([[$this->totpCode($secret), null], [null, $codes[0]]] as [$code, $recovery]) {
            try {
                $this->challenges()->verify($token, $code, $recovery);
                $this->fail('Expected the session failure to propagate.');
            } catch (RuntimeException $exception) {
                $this->assertSame('session store failed', $exception->getMessage());
            }
        }

        $challenge = AuthChallenge::query()->sole();
        $this->assertNull($challenge->consumed_at);
        $this->assertSame(0, $challenge->attempts);
        $this->assertNull($this->lastUsedStep($user));
        $this->assertSame(0, DB::table('two_factor_recovery_codes')->whereNotNull('used_at')->count());

        $this->app->forgetInstance(AuthSessionService::class);
        $this->app->forgetInstance(TwoFactorChallengeService::class);

        $this->assertArrayHasKey('access_token', $this->challenges()->verify($token, $this->totpCode($secret), null));
    }

    public function test_recovery_codes_work_when_the_secret_cannot_be_decrypted(): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $codes] = $this->enableTwoFactor($user);

        // Simulate a lost APP_KEY: the stored secret was encrypted with a
        // key the application no longer knows.
        $foreignKey = Encrypter::generateKey('aes-256-cbc');
        DB::table('user_two_factors')->where('user_id', $user->id)->update([
            'secret' => (new Encrypter($foreignKey, 'aes-256-cbc'))->encryptString($secret),
        ]);

        $token = $this->login($user)['challenge_token'];

        Log::spy();

        // The TOTP code cannot be checked: a counted failed attempt, not a 500.
        try {
            $this->challenges()->verify($token, $this->totpCode($secret), null);
            $this->fail('A secret encrypted with an unknown key must not be readable.');
        } catch (InvalidTwoFactorCode) {
        }

        $this->assertSame(1, AuthChallenge::query()->sole()->attempts);
        Log::shouldHaveReceived('warning')
            ->once()
            ->with('TOTP secret could not be decrypted.', ['user_id' => $user->id]);

        try {
            $this->management()->regenerateRecoveryCodes(
                $user,
                $this->authSession($user),
                self::PASSWORD,
                $this->totpCode($secret),
                null
            );
            $this->fail('Management operations must reject the code as well.');
        } catch (InvalidTwoFactorCode) {
        }

        $this->assertArrayHasKey('access_token', $this->challenges()->verify($token, null, $codes[0]));

        $this->management()->disable($user, $this->authSession($user), self::PASSWORD, null, $codes[1]);
        $this->assertDatabaseCount('user_two_factors', 0);
    }

    // ----- management -------------------------------------------------------

    public function test_setup_creates_a_pending_configuration(): void
    {
        $user = $this->createUser();

        $result = $this->management()->setup($user, $this->authSession($user), self::PASSWORD);

        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/D', $result['secret']);
        $this->assertStringContainsString('secret='.$result['secret'], $result['otpauth_uri']);
        $this->assertTrue(now()->addMinutes(10)->equalTo($result['expires_at']));

        $twoFactor = UserTwoFactor::findOrFail($user->id);
        $this->assertNull($twoFactor->confirmed_at);
        $this->assertSame($result['secret'], $twoFactor->secret);
    }

    public function test_repeated_setup_replaces_a_pending_secret(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);

        $first = $this->management()->setup($user, $session, self::PASSWORD);
        $this->travel(5)->minutes();
        $second = $this->management()->setup($user, $session, self::PASSWORD);

        $this->assertNotSame($first['secret'], $second['secret']);
        $this->assertSame($second['secret'], UserTwoFactor::findOrFail($user->id)->secret);
        $this->assertTrue(now()->addMinutes(10)->equalTo(UserTwoFactor::findOrFail($user->id)->setup_expires_at));
    }

    public function test_setup_never_replaces_a_confirmed_secret(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);

        $this->assertThrowsCode(TwoFactorStateConflict::class, 'two_factor_already_enabled',
            fn () => $this->management()->setup($user, $this->authSession($user), self::PASSWORD));
        $this->assertSame($secret, UserTwoFactor::findOrFail($user->id)->secret);
    }

    public function test_setup_requires_the_current_password(): void
    {
        $user = $this->createUser();

        $this->assertThrowsCode(InvalidCredentials::class, 'invalid_credentials',
            fn () => $this->management()->setup($user, $this->authSession($user), 'wrong-password-value'));
        $this->assertDatabaseCount('user_two_factors', 0);
    }

    public function test_confirm_activates_totp_and_revokes_all_sessions(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);
        $other = $this->authSession($user);
        $setup = $this->management()->setup($user, $session, self::PASSWORD);

        $codes = $this->management()->confirm($user, $session, $this->totpCode($setup['secret']));

        $this->assertCount(10, $codes);
        $twoFactor = UserTwoFactor::findOrFail($user->id);
        $this->assertNotNull($twoFactor->confirmed_at);
        $this->assertNull($twoFactor->setup_expires_at);
        $this->assertSame(app(TotpService::class)->currentStep(), $twoFactor->last_used_step);
        $this->assertSame($user->auth_version + 1, $user->fresh()->auth_version);

        foreach ([$session, $other] as $revoked) {
            $this->assertSame('two_factor_enabled', $revoked->fresh()->revocation_reason);
        }
    }

    public function test_activation_code_cannot_be_reused_for_the_next_login(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);
        $setup = $this->management()->setup($user, $session, self::PASSWORD);
        $code = $this->totpCode($setup['secret']);
        $this->management()->confirm($user, $session, $code);

        $token = $this->login($user->fresh())['challenge_token'];

        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->challenges()->verify($token, $code, null));

        // The next code works.
        $this->assertArrayHasKey('access_token',
            $this->challenges()->verify($token, $this->totpCode($setup['secret'], 1), null));
    }

    public function test_confirm_rejects_a_wrong_code_without_changes(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);
        $setup = $this->management()->setup($user, $session, self::PASSWORD);
        $wrong = $this->totpCode($setup['secret']) === '000000' ? '111111' : '000000';

        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->management()->confirm($user, $session, $wrong));

        $this->assertNull(UserTwoFactor::findOrFail($user->id)->confirmed_at);
        $this->assertNull($session->fresh()->revoked_at);
        $this->assertDatabaseCount('two_factor_recovery_codes', 0);
    }

    public function test_confirm_without_or_after_expired_setup_is_rejected(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);

        $this->assertThrowsCode(TwoFactorStateConflict::class, 'two_factor_setup_expired',
            fn () => $this->management()->confirm($user, $session, '123456'));

        $setup = $this->management()->setup($user, $session, self::PASSWORD);
        $this->travel(600)->seconds();

        $this->assertThrowsCode(TwoFactorStateConflict::class, 'two_factor_setup_expired',
            fn () => $this->management()->confirm($user, $session, $this->totpCode($setup['secret'])));
    }

    public function test_confirm_when_already_enabled_is_rejected(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);

        $this->assertThrowsCode(TwoFactorStateConflict::class, 'two_factor_already_enabled',
            fn () => $this->management()->confirm($user, $this->authSession($user), $this->totpCode($secret)));
    }

    public function test_disable_with_totp_code_removes_configuration_and_revokes_sessions(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $session = $this->authSession($user);

        $this->management()->disable($user, $session, self::PASSWORD, $this->totpCode($secret), null);

        $this->assertDatabaseCount('user_two_factors', 0);
        $this->assertDatabaseCount('two_factor_recovery_codes', 0);
        $this->assertSame('two_factor_disabled', $session->fresh()->revocation_reason);
        $this->assertSame($user->auth_version + 1, $user->fresh()->auth_version);
        $this->assertFalse($this->login($user->fresh())['two_factor_required']);
    }

    public function test_disable_with_recovery_code(): void
    {
        $user = $this->createUser();
        ['recovery_codes' => $codes] = $this->enableTwoFactor($user);

        $this->management()->disable($user, $this->authSession($user), self::PASSWORD, null, $codes[3]);

        $this->assertDatabaseCount('user_two_factors', 0);
    }

    public function test_disable_requires_password_and_valid_second_factor(): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $codes] = $this->enableTwoFactor($user);
        $session = $this->authSession($user);
        $wrong = $this->totpCode($secret) === '000000' ? '111111' : '000000';

        $this->assertThrowsCode(InvalidCredentials::class, 'invalid_credentials',
            fn () => $this->management()->disable($user, $session, 'wrong-password-value', $this->totpCode($secret), null));
        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->management()->disable($user, $session, self::PASSWORD, $wrong, null));
        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->management()->disable($user, $session, self::PASSWORD, null, 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA'));

        $this->assertTrue(UserTwoFactor::findOrFail($user->id)->isConfirmed());
        $this->assertNull($session->fresh()->revoked_at);
        $this->assertSame(0, DB::table('two_factor_recovery_codes')->whereNotNull('used_at')->count());
        $this->assertNotEmpty($codes);
    }

    public function test_disable_and_regenerate_require_enabled_totp(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);
        $this->management()->setup($user, $session, self::PASSWORD);

        $this->assertThrowsCode(TwoFactorStateConflict::class, 'two_factor_not_enabled',
            fn () => $this->management()->disable($user, $session, self::PASSWORD, '123456', null));
        $this->assertThrowsCode(TwoFactorStateConflict::class, 'two_factor_not_enabled',
            fn () => $this->management()->regenerateRecoveryCodes($user, $session, self::PASSWORD, '123456', null));
    }

    public function test_regenerate_replaces_codes_without_touching_sessions(): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $old] = $this->enableTwoFactor($user);
        $session = $this->authSession($user);

        $new = $this->management()->regenerateRecoveryCodes($user, $session, self::PASSWORD, $this->totpCode($secret), null);

        $this->assertCount(10, $new);
        $this->assertSame([], array_intersect($old, $new));
        $this->assertNull($session->fresh()->revoked_at);
        $this->assertSame($user->auth_version, $user->fresh()->auth_version);

        $token = $this->login($user)['challenge_token'];
        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->challenges()->verify($token, null, $old[0]));
        $this->assertArrayHasKey('access_token', $this->challenges()->verify($token, null, $new[0]));
    }

    public function test_code_used_for_regeneration_cannot_be_reused_for_login(): void
    {
        $user = $this->createUser();
        ['secret' => $secret] = $this->enableTwoFactor($user);
        $code = $this->totpCode($secret);

        $this->management()->regenerateRecoveryCodes($user, $this->authSession($user), self::PASSWORD, $code, null);

        $this->assertThrowsCode(InvalidTwoFactorCode::class, 'invalid_two_factor_code',
            fn () => $this->challenges()->verify($this->login($user)['challenge_token'], $code, null));
    }

    public function test_management_rejects_a_revoked_session(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);

        app(CredentialInvalidationService::class)->invalidateAll($user->id, 'password_reset');

        $this->assertThrowsCode(InvalidAuthSession::class, 'session_revoked',
            fn () => $this->management()->setup($user, $session, self::PASSWORD));
        $this->assertDatabaseCount('user_two_factors', 0);
    }

    public function test_management_rejects_an_expired_session(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);

        $this->travel(7)->days();

        $this->assertThrowsCode(InvalidAuthSession::class, 'session_expired',
            fn () => $this->management()->setup($user, $session, self::PASSWORD));
    }

    public function test_management_rejects_a_password_changed_after_verification(): void
    {
        $user = $this->createUser();
        $session = $this->authSession($user);
        $stale = $user->fresh();

        // Password changed without auth_version change (e.g. hash upgrade).
        $user->forceFill(['password' => 'another-secure-password'])->save();

        $this->assertThrowsCode(InvalidCredentials::class, 'invalid_credentials',
            fn () => $this->management()->setup($user->fresh(), $session, self::PASSWORD));
        $this->assertThrowsCode(InvalidAuthSession::class, 'session_revoked',
            fn () => $this->management()->setup($stale, $session, self::PASSWORD));
    }

    // ----- password reset ---------------------------------------------------

    private function resetPassword(User $user): void
    {
        $token = Password::broker('users')->createToken($user);

        app(ResetPasswordService::class)->reset($user->email, $token, 'brand-new-secure-password');
    }

    public function test_password_reset_keeps_totp_and_invalidates_challenges(): void
    {
        $user = $this->createUser();
        ['secret' => $secret, 'recovery_codes' => $codes] = $this->enableTwoFactor($user);
        $token = $this->login($user)['challenge_token'];

        $this->resetPassword($user);

        $twoFactor = UserTwoFactor::findOrFail($user->id);
        $this->assertTrue($twoFactor->isConfirmed());
        $this->assertSame($secret, $twoFactor->secret);
        $this->assertSame(10, DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->count());

        $this->assertThrowsCode(InvalidChallenge::class, 'invalid_challenge',
            fn () => $this->challenges()->verify($token, $this->totpCode($secret), null));

        $result = app(LoginService::class)->login($user->email, 'brand-new-secure-password');
        $this->assertTrue($result['two_factor_required']);
        $this->assertArrayHasKey('access_token',
            $this->challenges()->verify($result['challenge_token'], null, $codes[0]));
    }

    public function test_password_reset_removes_a_pending_setup(): void
    {
        $user = $this->createUser();
        $this->management()->setup($user, $this->authSession($user), self::PASSWORD);

        $this->resetPassword($user);

        $this->assertDatabaseCount('user_two_factors', 0);
    }
}
