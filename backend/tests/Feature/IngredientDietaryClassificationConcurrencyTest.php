<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class IngredientDietaryClassificationConcurrencyTest extends TestCase
{
    private const WORKER = <<<'PHP'
        require 'tests/bootstrap.php';
        $app = require 'bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        if (! $app->environment('testing') ||
            Illuminate\Support\Facades\DB::selectOne('SELECT current_database() AS name')->name !== 'mealmind_test') {
            exit(2);
        }

        [$ingredient, $property, $value, $assessmentId, $pause] = json_decode(fgets(STDIN), true, flags: JSON_THROW_ON_ERROR);
        $writer = app(App\Services\Ingredients\IngredientDietaryPropertyWriter::class);
        $status = App\Enums\DietaryPropertyStatus::from($value);
        $reviewed = $assessmentId === null ? null : $writer->readForCorrection($assessmentId);

        echo 'pid:'.Illuminate\Support\Facades\DB::selectOne('SELECT pg_backend_pid() AS pid')->pid.PHP_EOL;
        flush();

        if ($pause) {
            $paused = false;
            Illuminate\Support\Facades\DB::listen(function (Illuminate\Database\Events\QueryExecuted $event) use (&$paused): void {
                if (! $paused && str_starts_with($event->sql, 'select * from "ingredient_dietary_properties"') && str_ends_with($event->sql, 'for update')) {
                    $paused = true;
                    echo 'assessment-read'.PHP_EOL;
                    flush();
                    fgets(STDIN);
                }
            });
        }

        try {
            if ($reviewed === null) {
                $writer->write($ingredient, $property, $status, 'test:'.$value);
            } else {
                $writer->correct($reviewed, $status, 'test:'.$value, 'Reviewed.');
            }
            echo 'ok'.PHP_EOL;
        } catch (App\Services\Ingredients\DietaryClassificationConflict) {
            echo 'conflict'.PHP_EOL;
        } catch (App\Services\Ingredients\StaleDietaryAssessment) {
            echo 'stale'.PHP_EOL;
        }
        PHP;

    private Ingredient $ingredient;

    private DietaryProperty $property;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mealmind_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);

        $this->ingredient = Ingredient::factory()->create();
        $this->property = DietaryProperty::factory()->allergen()->create();
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->ingredient)) {
                $this->ingredient->delete();
            }
            if (isset($this->property)) {
                $this->property->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_concurrent_first_writes_return_one_assessment_and_one_domain_conflict(): void
    {
        $this->assertSame(['conflict', 'ok'], $this->runCompetingWrites(['present', 'absent']));

        $assessment = $this->ingredient->dietaryProperties()->sole();
        $this->assertSame($this->property->id, $assessment->dietary_property_id);
        $this->assertSame('test:'.$assessment->status->value, $assessment->source);
    }

    public function test_concurrent_corrections_based_on_the_same_read_save_only_one_change(): void
    {
        $assessment = app(IngredientDietaryPropertyWriter::class)->write(
            $this->ingredient->id, $this->property->id, DietaryPropertyStatus::Present, 'test:original',
        );

        $this->assertSame(['ok', 'stale'], $this->runCompetingWrites(['absent', 'unknown'], $assessment->id));
        $history = DB::table('ingredient_dietary_property_corrections')->where('assessment_id', $assessment->id)->sole();
        $current = $assessment->fresh();
        $this->assertSame('test:original', json_decode($history->previous_assessment, true)['source']);
        $this->assertSame($current->status->value, json_decode($history->corrected_assessment, true)['status']);
        $this->assertSame('test:'.$current->status->value, $current->source);
    }

    public function test_direct_insert_and_writer_racing_to_create_a_pair_do_not_deadlock(): void
    {
        $input = new InputStream;
        $input->write(json_encode([$this->ingredient->id, $this->property->id, 'absent', null, true], JSON_THROW_ON_ERROR)."\n");
        $worker = new Process([PHP_BINARY, '-r', self::WORKER], base_path(), ['APP_ENV' => 'testing'], $input, 30);
        $worker->start();

        try {
            $this->assertTrue($worker->waitUntil(fn () => str_contains($worker->getOutput(), 'assessment-read')));
            DB::transaction(function () use ($input, $worker): void {
                DB::statement("SET LOCAL lock_timeout = '3s'");
                $now = now();
                DB::table('ingredient_dietary_properties')->insert([
                    'ingredient_id' => $this->ingredient->id,
                    'dietary_property_id' => $this->property->id,
                    'status' => 'present',
                    'source' => 'test:direct-insert',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $input->write("continue\n");
                $input->close();
                $this->awaitLocks([$worker], '%insert into "ingredient_dietary_properties"%on conflict do nothing%');
            });

            $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
            $this->assertStringEndsWith("conflict\n", $worker->getOutput());
            $assessment = $this->ingredient->dietaryProperties()->sole();
            $this->assertSame(DietaryPropertyStatus::Present, $assessment->status);
            $this->assertSame('test:direct-insert', $assessment->source);
            $this->assertDatabaseCount('ingredient_dietary_property_corrections', 0);
        } finally {
            $worker->stop(0);
        }
    }

    /** @param list<string> $statuses */
    private function runCompetingWrites(array $statuses, ?int $assessmentId = null): array
    {
        $workers = [];
        DB::beginTransaction();
        try {
            Ingredient::query()->lockForUpdate()->findOrFail($this->ingredient->id);
            foreach ($statuses as $status) {
                $worker = new Process(
                    [PHP_BINARY, '-r', self::WORKER],
                    base_path(),
                    ['APP_ENV' => 'testing'],
                    json_encode([$this->ingredient->id, $this->property->id, $status, $assessmentId, false], JSON_THROW_ON_ERROR),
                    30,
                );
                $workers[] = $worker;
                $worker->start();
            }

            $this->awaitLocks($workers, '%from "ingredients"%for no key update%');
            DB::commit();

            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = str($worker->getOutput())->trim()->afterLast("\n")->toString();
            }
            sort($results);

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($workers as $worker) {
                $worker->stop(0);
            }
        }
    }

    /** @param list<Process> $workers */
    private function awaitLocks(array $workers, string $query): void
    {
        $deadline = microtime(true) + 10;
        do {
            $pids = [];
            foreach ($workers as $worker) {
                $this->assertTrue($worker->isRunning(), $worker->getOutput().$worker->getErrorOutput());
                if (preg_match('/\Apid:(\d+)\R/', $worker->getOutput(), $matches) === 1) {
                    $pids[] = (int) $matches[1];
                }
            }

            if (count($pids) === count($workers)) {
                DB::select('SELECT pg_stat_clear_snapshot()');
                $blocked = DB::table('pg_stat_activity')->whereIn('pid', $pids)
                    ->where('wait_event_type', 'Lock')
                    ->where('query', 'like', $query)
                    ->count();
                if ($blocked === count($workers)) {
                    return;
                }
            }
            usleep(20000);
        } while (microtime(true) < $deadline);

        $this->fail('Workers did not reach the expected database lock: '.$query);
    }
}
