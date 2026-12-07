<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\TwoFactorManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Mockery;
use RuntimeException;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\Concerns\InteractsWithTwoFactor;
use Tests\TestCase;

/**
 * TOTP secrets, recovery codes, challenge tokens and passwords must never
 * reach the logs, on success or failure paths (#26).
 */
class TwoFactorLoggingTest extends TestCase
{
    use AuthenticatesWithJwt;
    use InteractsWithTwoFactor;
    use RefreshDatabase;

    private const PASSWORD = 'secure-test-password';

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureJwt();
        $this->freezeTotpTime();
        config(['security.rate_limits.two_factor_manage.attempts' => 50]);

        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            $this->logged[] = $event->message.' '.json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
        });
    }

    private function csrfHeaders(): array
    {
        return [
            'Origin' => config('cors.allowed_origins')[0],
            'X-MealMind-CSRF' => '1',
        ];
    }

    /**
     * @param  list<string>  $sensitive
     */
    private function assertNothingSensitiveLogged(array $sensitive): void
    {
        $log = implode("\n", $this->logged);
        $compact = str_replace(['-', ' '], '', $log);

        foreach (array_filter($sensitive) as $value) {
            $this->assertStringNotContainsString($value, $log);
            $this->assertStringNotContainsString(str_replace(['-', ' '], '', $value), $compact);
        }
    }

    public function test_full_flow_with_failures_logs_no_secrets(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $headers = $this->bearer($user);

        $setup = $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers)->assertOk();
        $secret = $setup->json('data.secret');
        $activationCode = $this->totpCode($secret);

        $this->postJson('/api/auth/2fa/setup', ['current_password' => 'wrong-password-value'], $headers)->assertUnauthorized();
        $this->postJson('/api/auth/2fa/confirm', ['code' => 'abc'], $headers)->assertStatus(422);

        $codes = $this->postJson('/api/auth/2fa/confirm', ['code' => $activationCode], $headers)
            ->assertOk()->json('data.recovery_codes');

        $token = $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => self::PASSWORD], $this->csrfHeaders())
            ->json('data.challenge_token');

        $this->postJson('/api/auth/2fa/verify', ['challenge_token' => $token, 'code' => $activationCode], $this->csrfHeaders())->assertUnauthorized();
        $this->postJson('/api/auth/2fa/verify', ['challenge_token' => $token, 'recovery_code' => 'AAAAA-AAAAA'], $this->csrfHeaders())->assertUnauthorized();
        $this->postJson('/api/auth/2fa/verify', ['challenge_token' => $token, 'code' => '1', 'recovery_code' => $codes[1]], $this->csrfHeaders())->assertStatus(422);

        $session = $this->postJson('/api/auth/2fa/verify', ['challenge_token' => $token, 'recovery_code' => $codes[0]], $this->csrfHeaders())
            ->assertOk();
        $access = ['Authorization' => 'Bearer '.$session->json('data.access_token')];

        $newCodes = $this->postJson('/api/auth/2fa/recovery-codes', [
            'current_password' => self::PASSWORD,
            'code' => $this->totpCode($secret, 1),
        ], $access)->assertOk()->json('data.recovery_codes');

        $this->deleteJson('/api/auth/2fa', ['current_password' => self::PASSWORD, 'recovery_code' => $codes[2]], $access)
            ->assertUnauthorized();
        $this->deleteJson('/api/auth/2fa', ['current_password' => self::PASSWORD, 'recovery_code' => $newCodes[0]], $access)
            ->assertOk();

        $this->assertNothingSensitiveLogged([
            $secret,
            $setup->json('data.otpauth_uri'),
            $activationCode,
            $token,
            self::PASSWORD,
            'wrong-password-value',
            ...$codes,
            ...$newCodes,
        ]);
    }

    public function test_unexpected_failure_logs_only_the_exception_type(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $headers = $this->bearer($user);
        $leak = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

        $service = Mockery::mock(TwoFactorManagementService::class);
        $service->shouldReceive('setup')->andThrow(new RuntimeException('failed for secret '.$leak.' and '.self::PASSWORD));
        $this->app->instance(TwoFactorManagementService::class, $service);

        $response = $this->postJson('/api/auth/2fa/setup', ['current_password' => self::PASSWORD], $headers);

        $response->assertStatus(500)->assertJsonPath('error.code', 'internal_error');
        $this->assertStringNotContainsString($leak, $response->getContent());

        $this->assertCount(1, $this->logged);
        $this->assertStringContainsString('Security-sensitive operation failed.', $this->logged[0]);
        $this->assertStringContainsString('RuntimeException', $this->logged[0]);
        $this->assertNothingSensitiveLogged([$leak, self::PASSWORD]);
    }

    public function test_validation_errors_do_not_echo_submitted_values(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $response = $this->deleteJson('/api/auth/2fa', [
            'current_password' => str_repeat('p', 129),
            'code' => '12345x',
            'recovery_code' => 'SECRETRECOVERYVALUE',
        ], $this->bearer($user));

        $response->assertStatus(422);
        $this->assertStringNotContainsString('12345x', $response->getContent());
        $this->assertStringNotContainsString('SECRETRECOVERYVALUE', $response->getContent());
        $this->assertStringNotContainsString(str_repeat('p', 129), $response->getContent());
    }
}
