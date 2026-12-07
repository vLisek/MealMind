<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\AuthSessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PasswordResetConcurrencyTest extends TestCase
{
    public function test_concurrent_password_reset_consumes_token_only_once(): void
    {
        $this->assertSame(
            'mealmind_test',
            DB::selectOne(
                'SELECT current_database() AS name'
            )->name
        );

        $this->assertSame(
            0,
            DB::connection()->transactionLevel()
        );

        $this->artisan('migrate', [
            '--force' => true,
        ])->assertExitCode(0);

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);

        $user = User::factory()->create();

        $processes = [];

        try {
            $issued = app(AuthSessionService::class)
                ->create($user);

            $token = Password::broker('users')
                ->createToken($user);

            $worker = <<<'PHP'
                require 'tests/bootstrap.php';

                $app = require 'bootstrap/app.php';

                $app->make(
                    Illuminate\Contracts\Console\Kernel::class
                )->bootstrap();

                if (
                    ! $app->environment('testing')
                    || Illuminate\Support\Facades\DB::selectOne(
                        'SELECT current_database() AS name'
                    )->name !== 'mealmind_test'
                ) {
                    exit(2);
                }

                $payload = json_decode(
                    stream_get_contents(STDIN),
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );

                $pid = Illuminate\Support\Facades\DB::selectOne(
                    'SELECT pg_backend_pid() AS pid'
                )->pid;

                echo 'pid:'.$pid.PHP_EOL;
                flush();

                try {
                    app(
                        App\Services\Auth\ResetPasswordService::class
                    )->reset(
                        $payload['email'],
                        $payload['token'],
                        $payload['password']
                    );

                    echo 'ok'.PHP_EOL;
                } catch (
                    App\Exceptions\Auth\InvalidResetToken $exception
                ) {
                    echo $exception->errorCode.PHP_EOL;
                }
                PHP;

            DB::beginTransaction();

            User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $passwords = [
                'first-concurrent-password',
                'second-concurrent-password',
            ];

            foreach ($passwords as $password) {
                $process = new Process(
                    [PHP_BINARY, '-r', $worker],
                    base_path(),
                    ['APP_ENV' => 'testing'],
                    json_encode([
                        'email' => $user->email,
                        'token' => $token,
                        'password' => $password,
                    ], JSON_THROW_ON_ERROR),
                    30
                );

                $processes[] = $process;

                $process->start();
            }

            $deadline = microtime(true) + 12;

            $bothBlocked = false;

            do {
                $pids = [];

                foreach ($processes as $process) {
                    $process->isRunning();

                    if (preg_match(
                        '/\A\s*pid:(\d+)\R/',
                        $process->getOutput(),
                        $matches
                    )) {
                        $pids[] = (int) $matches[1];
                    }
                }

                if (count($pids) === 2) {
                    DB::select(
                        'SELECT pg_stat_clear_snapshot()'
                    );

                    $blocked = DB::table('pg_stat_activity')
                        ->whereIn('pid', $pids)
                        ->where('wait_event_type', 'Lock')
                        ->count();

                    if ($blocked === 2) {
                        $bothBlocked = true;

                        break;
                    }
                }

                usleep(20000);
            } while (microtime(true) < $deadline);

            $diagnostics = [];

            foreach ($processes as $index => $process) {
                $diagnostics[] = [
                    'worker' => $index + 1,
                    'running' => $process->isRunning(),
                    'exit_code' => $process->getExitCode(),
                    'stdout' => $process->getOutput(),
                    'stderr' => $process->getErrorOutput(),
                ];
            }

            $this->assertTrue(
                $bothBlocked,
                'Both password reset requests must wait for a database lock.'
                    .PHP_EOL
                    .json_encode(
                        $diagnostics,
                        JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
                    )
            );

            DB::commit();

            $results = [];

            foreach ($processes as $index => $process) {
                $this->assertSame(0, $process->wait());

                $lines = explode(
                    "\n",
                    trim($process->getOutput())
                );

                $results[$index] = trim(end($lines));
            }

            $sortedResults = $results;

            sort($sortedResults);

            $this->assertSame(
                ['invalid_reset_token', 'ok'],
                $sortedResults
            );

            $winner = array_search(
                'ok',
                $results,
                true
            );

            $user->refresh();

            foreach ($passwords as $index => $password) {
                $this->assertSame(
                    $index === $winner,
                    Hash::check($password, $user->password)
                );
            }

            $this->assertSame(
                1,
                $user->auth_version
            );

            $this->assertDatabaseMissing(
                'password_reset_tokens',
                ['email' => $user->email]
            );

            $session = $issued['session']->refresh();

            $this->assertNotNull(
                $session->revoked_at
            );

            $this->assertSame(
                'password_reset',
                $session->revocation_reason
            );
        } finally {
            if (DB::connection()->transactionLevel() > 0) {
                DB::rollBack();
            }

            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }

            DB::table('password_reset_tokens')
                ->where('email', $user->email)
                ->delete();

            User::query()
                ->whereKey($user->id)
                ->delete();
        }
    }
}
