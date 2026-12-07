<?php

namespace Tests\Feature;

use App\Models\AuthChallenge;
use App\Models\AuthSession;
use App\Models\User;
use App\Models\UserTwoFactor;
use App\Services\Auth\AuthSessionService;
use App\Services\Auth\LoginService;
use App\Services\Auth\RecoveryCodeService;
use App\Services\Auth\TotpService;
use App\Services\Auth\TwoFactorManagementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real concurrency on PostgreSQL (#26): two independent PHP processes
 * race for the same user while the test holds the user's row lock, so
 * both are guaranteed to wait and then run against each other.
 *
 * Built on the pattern of RefreshConcurrencyTest and
 * PasswordResetConcurrencyTest; no RefreshDatabase, data is committed
 * and removed in tearDown.
 */
class TwoFactorConcurrencyTest extends TestCase
{
    private const PASSWORD = 'secure-test-password';

    private const WORKER = <<<'PHP'
        require 'tests/bootstrap.php';

        $app = require 'bootstrap/app.php';

        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        if (
            ! $app->environment('testing')
            || Illuminate\Support\Facades\DB::selectOne(
                'SELECT current_database() AS name'
            )->name !== 'mealmind_test'
        ) {
            exit(2);
        }

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);

        $payload = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);

        $pid = Illuminate\Support\Facades\DB::selectOne('SELECT pg_backend_pid() AS pid')->pid;

        echo 'pid:'.$pid.PHP_EOL;
        flush();

        $user = fn () => App\Models\User::query()->findOrFail($payload['user_id']);
        $session = fn () => App\Models\AuthSession::query()->findOrFail($payload['session_id']);

        try {
            $result = match ($payload['op']) {
                'verify' => (function () use ($payload) {
                    app(App\Services\Auth\TwoFactorChallengeService::class)->verify(
                        $payload['token'],
                        $payload['code'] ?? null,
                        $payload['recovery_code'] ?? null
                    );

                    return 'ok';
                })(),
                'login' => (function () use ($payload) {
                    $result = app(App\Services\Auth\LoginService::class)
                        ->login($payload['email'], $payload['password']);

                    return $result['two_factor_required']
                        ? 'challenge'
                        : 'session:'.$result['session']->id;
                })(),
                'confirm' => (function () use ($payload, $user, $session) {
                    app(App\Services\Auth\TwoFactorManagementService::class)
                        ->confirm($user(), $session(), $payload['code']);

                    return 'ok';
                })(),
                'setup' => (function () use ($payload, $user, $session) {
                    app(App\Services\Auth\TwoFactorManagementService::class)
                        ->setup($user(), $session(), $payload['password']);

                    return 'ok';
                })(),
                'reset' => (function () use ($payload) {
                    app(App\Services\Auth\ResetPasswordService::class)
                        ->reset($payload['email'], $payload['token'], $payload['password']);

                    return 'ok';
                })(),
            };

            echo $result.PHP_EOL;
        } catch (
            App\Exceptions\Auth\InvalidChallenge
            | App\Exceptions\Auth\InvalidTwoFactorCode
            | App\Exceptions\Auth\InvalidAuthSession
            | App\Exceptions\Auth\InvalidCredentials
            | App\Exceptions\Auth\InvalidResetToken
            | App\Exceptions\Auth\TwoFactorStateConflict $exception
        ) {
            echo $exception->errorCode.PHP_EOL;
        }
        PHP;

    private ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mealmind_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, DB::connection()->transactionLevel());

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);

        $this->user = User::factory()->create(['password' => self::PASSWORD]);
    }

    protected function tearDown(): void
    {
        if (DB::connection()->transactionLevel() > 0) {
            DB::rollBack();
        }

        if ($this->user !== null) {
            DB::table('password_reset_tokens')->where('email', $this->user->email)->delete();

            // Cascades to TOTP rows, recovery codes, challenges and sessions.
            User::query()->whereKey($this->user->id)->delete();
        }

        parent::tearDown();
    }

    // ----- scenarios --------------------------------------------------------

    public function test_same_totp_code_is_accepted_only_once(): void
    {
        ['secret' => $secret] = $this->enableTwoFactor();
        $code = $this->currentCode($secret);

        $results = $this->race([
            ['op' => 'verify', 'token' => $this->challenge(), 'code' => $code],
            ['op' => 'verify', 'token' => $this->challenge(), 'code' => $code],
        ]);

        $this->assertSame(['invalid_two_factor_code', 'ok'], $this->sorted($results));
        $this->assertSame(1, AuthSession::query()->where('user_id', $this->user->id)->count());
        $this->assertSame(1, AuthChallenge::query()->where('user_id', $this->user->id)->whereNotNull('consumed_at')->count());
    }

    public function test_same_challenge_is_used_only_once(): void
    {
        ['secret' => $secret] = $this->enableTwoFactor();
        $token = $this->challenge();
        $step = app(TotpService::class)->currentStep();

        // Two different valid codes: only the challenge itself can stop the
        // second request.
        $results = $this->race([
            ['op' => 'verify', 'token' => $token, 'code' => app(TotpService::class)->codeForStep($secret, $step)],
            ['op' => 'verify', 'token' => $token, 'code' => app(TotpService::class)->codeForStep($secret, $step + 1)],
        ]);

        $this->assertSame(['invalid_challenge', 'ok'], $this->sorted($results));
        $this->assertSame(1, AuthSession::query()->where('user_id', $this->user->id)->count());
    }

    public function test_same_recovery_code_is_used_only_once(): void
    {
        ['recovery_codes' => $codes] = $this->enableTwoFactor();

        $results = $this->race([
            ['op' => 'verify', 'token' => $this->challenge(), 'recovery_code' => $codes[0]],
            ['op' => 'verify', 'token' => $this->challenge(), 'recovery_code' => $codes[0]],
        ]);

        $this->assertSame(['invalid_two_factor_code', 'ok'], $this->sorted($results));
        $this->assertSame(1, DB::table('two_factor_recovery_codes')
            ->where('user_id', $this->user->id)->whereNotNull('used_at')->count());
        $this->assertSame(1, AuthSession::query()->where('user_id', $this->user->id)->count());
    }

    public function test_attempt_counter_is_safe_under_concurrent_failures(): void
    {
        ['secret' => $secret] = $this->enableTwoFactor();
        $token = $this->challenge();
        AuthChallenge::query()->where('token_hash', hash('sha256', $token))->update(['attempts' => 4]);
        $wrong = $this->currentCode($secret) === '000000' ? '111111' : '000000';

        $results = $this->race([
            ['op' => 'verify', 'token' => $token, 'code' => $wrong],
            ['op' => 'verify', 'token' => $token, 'code' => $wrong],
        ]);

        $this->assertSame(['invalid_challenge', 'invalid_two_factor_code'], $this->sorted($results));
        $this->assertSame(5, (int) AuthChallenge::query()->where('token_hash', hash('sha256', $token))->value('attempts'));
    }

    public function test_activation_and_login_never_yield_a_session_without_second_factor(): void
    {
        $session = app(AuthSessionService::class)->create($this->user)['session'];
        $setup = app(TwoFactorManagementService::class)->setup($this->user, $session, self::PASSWORD);

        // Activation queues for the user's lock first, the login second.
        $results = $this->race([
            ['op' => 'confirm', 'user_id' => $this->user->id, 'session_id' => $session->id, 'code' => $this->currentCode($setup['secret'])],
            ['op' => 'login', 'email' => $this->user->email, 'password' => self::PASSWORD],
        ], queueInOrder: true);

        $this->assertSame('ok', $results[0]);

        // The login verified the password before the activation committed.
        // It either sees the activation under the lock (challenge) or
        // notices the changed auth_version and rejects the credentials
        // (#23 behaviour) - never a full session.
        $this->assertContains($results[1], ['challenge', 'invalid_credentials']);

        // Invariant regardless of order: no active session exists that was
        // issued without the second factor.
        $this->assertSame(0, AuthSession::query()
            ->where('user_id', $this->user->id)->whereNull('revoked_at')->count());
    }

    public function test_login_queued_before_activation_gets_a_session_that_activation_revokes(): void
    {
        $session = app(AuthSessionService::class)->create($this->user)['session'];
        $setup = app(TwoFactorManagementService::class)->setup($this->user, $session, self::PASSWORD);

        $results = $this->race([
            ['op' => 'login', 'email' => $this->user->email, 'password' => self::PASSWORD],
            ['op' => 'confirm', 'user_id' => $this->user->id, 'session_id' => $session->id, 'code' => $this->currentCode($setup['secret'])],
        ], queueInOrder: true);

        $this->assertSame('ok', $results[1]);

        // Login runs two short transactions (password verification from #23,
        // then the TOTP decision). If the activation slips in between, the
        // re-check of auth_version rejects the login; otherwise the login
        // finishes first and the activation revokes its session.
        if ($results[0] === 'invalid_credentials') {
            $this->assertSame(0, AuthSession::query()
                ->where('user_id', $this->user->id)->where('created_at', '>', $session->created_at)->count());
        } else {
            $this->assertStringStartsWith('session:', $results[0]);

            $loginSession = AuthSession::query()->findOrFail(substr($results[0], strlen('session:')));
            $this->assertSame('two_factor_enabled', $loginSession->revocation_reason);
        }

        $this->assertSame(0, AuthSession::query()
            ->where('user_id', $this->user->id)->whereNull('revoked_at')->count());
    }

    public function test_management_request_cannot_change_totp_after_a_concurrent_password_reset(): void
    {
        $session = app(AuthSessionService::class)->create($this->user)['session'];
        $resetToken = Password::broker('users')->createToken($this->user);

        // The setup request starts before the reset commits but takes the
        // user's lock only after it.
        $results = $this->race([
            ['op' => 'reset', 'email' => $this->user->email, 'token' => $resetToken, 'password' => 'brand-new-secure-password'],
            ['op' => 'setup', 'user_id' => $this->user->id, 'session_id' => $session->id, 'password' => self::PASSWORD],
        ], queueInOrder: true);

        $this->assertSame(['ok', 'session_revoked'], $results);
        $this->assertSame(0, UserTwoFactor::query()->whereKey($this->user->id)->count());
    }

    public function test_pending_setup_created_before_a_concurrent_reset_is_removed(): void
    {
        $session = app(AuthSessionService::class)->create($this->user)['session'];
        $resetToken = Password::broker('users')->createToken($this->user);

        $results = $this->race([
            ['op' => 'setup', 'user_id' => $this->user->id, 'session_id' => $session->id, 'password' => self::PASSWORD],
            ['op' => 'reset', 'email' => $this->user->email, 'token' => $resetToken, 'password' => 'brand-new-secure-password'],
        ], queueInOrder: true);

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame(0, UserTwoFactor::query()->whereKey($this->user->id)->count());
        $this->assertSame('password_reset', $session->fresh()->revocation_reason);
    }

    // ----- helpers ----------------------------------------------------------

    /**
     * @return array{secret: string, recovery_codes: list<string>}
     */
    private function enableTwoFactor(): array
    {
        $secret = app(TotpService::class)->generateSecret();

        $codes = DB::transaction(function () use ($secret) {
            $twoFactor = new UserTwoFactor;
            $twoFactor->forceFill([
                'user_id' => $this->user->id,
                'secret' => $secret,
                'setup_expires_at' => null,
                'confirmed_at' => now('UTC')->startOfSecond(),
            ])->save();

            return app(RecoveryCodeService::class)->replace($this->user);
        });

        return ['secret' => $secret, 'recovery_codes' => $codes];
    }

    private function challenge(): string
    {
        $result = app(LoginService::class)->login($this->user->email, self::PASSWORD);

        $this->assertTrue($result['two_factor_required']);

        return $result['challenge_token'];
    }

    private function currentCode(string $secret): string
    {
        $totp = app(TotpService::class);

        return $totp->codeForStep($secret, $totp->currentStep());
    }

    /**
     * @param  list<string>  $results
     * @return list<string>
     */
    private function sorted(array $results): array
    {
        sort($results);

        return $results;
    }

    /**
     * Run the payloads in separate PHP processes while the user's row is
     * locked by the test; release the lock once every worker waits for it.
     *
     * With $queueInOrder each worker is started only after the previous
     * one is already waiting, so PostgreSQL grants the lock in that order.
     *
     * @param  list<array<string, mixed>>  $payloads
     * @return list<string> last output line of each worker, in payload order
     */
    private function race(array $payloads, bool $queueInOrder = false): array
    {
        $processes = [];

        try {
            DB::beginTransaction();

            User::query()->whereKey($this->user->id)->lockForUpdate()->firstOrFail();

            foreach ($payloads as $payload) {
                $process = new Process(
                    [PHP_BINARY, '-r', self::WORKER],
                    base_path(),
                    ['APP_ENV' => 'testing'],
                    json_encode($payload, JSON_THROW_ON_ERROR),
                    60
                );

                $processes[] = $process;
                $process->start();

                if ($queueInOrder) {
                    $this->waitUntilBlocked($processes);
                }
            }

            $this->waitUntilBlocked($processes);

            DB::commit();

            $results = [];

            foreach ($processes as $index => $process) {
                $this->assertSame(0, $process->wait(), $this->diagnostics($processes));

                $lines = explode("\n", trim($process->getOutput()));
                $results[$index] = trim(end($lines));
            }

            return $results;
        } finally {
            if (DB::connection()->transactionLevel() > 0) {
                DB::rollBack();
            }

            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }
        }
    }

    /**
     * @param  list<Process>  $processes
     */
    private function waitUntilBlocked(array $processes): void
    {
        $deadline = microtime(true) + 20;

        do {
            $pids = [];

            foreach ($processes as $process) {
                $process->isRunning();

                if (preg_match('/\A\s*pid:(\d+)\R/', $process->getOutput(), $matches)) {
                    $pids[] = (int) $matches[1];
                }
            }

            if (count($pids) === count($processes)) {
                DB::select('SELECT pg_stat_clear_snapshot()');

                $blocked = DB::table('pg_stat_activity')
                    ->whereIn('pid', $pids)
                    ->where('wait_event_type', 'Lock')
                    ->count();

                if ($blocked === count($processes)) {
                    return;
                }
            }

            usleep(20000);
        } while (microtime(true) < $deadline);

        $this->fail('Workers did not wait for the user lock.'.PHP_EOL.$this->diagnostics($processes));
    }

    /**
     * @param  list<Process>  $processes
     */
    private function diagnostics(array $processes): string
    {
        return json_encode(array_map(fn (Process $process) => [
            'running' => $process->isRunning(),
            'exit_code' => $process->getExitCode(),
            'stdout' => $process->getOutput(),
            'stderr' => $process->getErrorOutput(),
        ], $processes), JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
