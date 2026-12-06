<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\AuthSessionService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RefreshConcurrencyTest extends TestCase
{
    public function test_concurrent_refresh_detects_replay(): void
    {
        $this->assertSame(
            'mealmind_test',
            DB::selectOne('SELECT current_database() AS name')->name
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

            $session = $issued['session'];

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

                config([
                    'security.jwt.secret' => str_repeat('ab', 32),
                    'security.jwt.access_ttl_seconds' => 900,
                    'security.session.ttl_seconds' => 604800,
                ]);

                $token = stream_get_contents(STDIN);

                $pid = Illuminate\Support\Facades\DB::selectOne(
                    'SELECT pg_backend_pid() AS pid'
                )->pid;

                echo 'pid:'.$pid.PHP_EOL;
                flush();

                try {
                    app(
                        App\Services\Auth\RefreshSessionService::class
                    )->refresh($token);

                    echo 'ok'.PHP_EOL;
                } catch (
                    App\Exceptions\Auth\InvalidRefreshToken $exception
                ) {
                    echo $exception->errorCode.PHP_EOL;
                }
                PHP;

            DB::beginTransaction();

            User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            for ($i = 0; $i < 2; $i++) {
                $process = new Process(
                    [PHP_BINARY, '-r', $worker],
                    base_path(),
                    ['APP_ENV' => 'testing'],
                    $issued['refresh_token'],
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
                    DB::select('SELECT pg_stat_clear_snapshot()');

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
                'Both refresh requests must wait for a database lock.'
                    .PHP_EOL
                    .json_encode(
                        $diagnostics,
                        JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
                    )
            );

            DB::commit();

            $results = [];

            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait());

                $lines = explode(
                    "\n",
                    trim($process->getOutput())
                );

                $results[] = trim(end($lines));
            }

            sort($results);

            $this->assertSame(
                ['ok', 'refresh_token_reused'],
                $results
            );

            $session->refresh();

            $this->assertNotNull($session->revoked_at);

            $this->assertSame(
                'refresh_token_reused',
                $session->revocation_reason
            );

            $this->assertSame(
                2,
                $session->refreshTokens()->count()
            );

            $this->assertSame(
                1,
                $session->refreshTokens()
                    ->whereNotNull('used_at')
                    ->count()
            );

            $this->assertSame(
                1,
                $session->refreshTokens()
                    ->whereNull('used_at')
                    ->count()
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

            User::query()
                ->whereKey($user->id)
                ->delete();
        }
    }
}
