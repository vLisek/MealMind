<?php

namespace App\Console\Commands;

use App\Enums\NutritionStatus;
use App\Exceptions\Ingredients\UsdaDatasetError;
use App\Models\IngredientNutrition;
use App\Services\Ingredients\Usda\ImportOutcome;
use App\Services\Ingredients\Usda\UsdaCatalogWriter;
use App\Services\Ingredients\Usda\UsdaDataset;
use App\Services\Ingredients\Usda\UsdaRecord;
use App\Services\Ingredients\Usda\UsdaRecordMapper;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Exit codes: 0 finished (rejected records are listed in the report), 1 failure
 * while writing, 2 dataset or option error before any write, 3 another import
 * is running.
 */
class ImportUsdaIngredients extends Command
{
    public const EXIT_ALREADY_RUNNING = 3;

    /** Key of the PostgreSQL advisory lock that serializes imports. */
    public const LOCK_KEY = 'mealmind:ingredients:import-usda';

    private const MAX_LISTED_ERRORS = 20;

    protected $signature = 'ingredients:import-usda
        {--path= : Directory with the unpacked CSV files}
        {--source-version= : Release identifier from config/ingredients.php}
        {--dry-run : Validate and predict without writing anything}';

    protected $description = 'Import USDA FoodData Central SR Legacy into the ingredient catalog';

    public function handle(UsdaRecordMapper $mapper, UsdaCatalogWriter $writer): int
    {
        $path = (string) $this->option('path');
        $version = (string) $this->option('source-version');
        $dryRun = (bool) $this->option('dry-run');
        $releases = config('ingredients.usda.releases', []);

        if ($path === '' || $version === '') {
            $this->error('Both --path and --source-version are required.');

            return self::INVALID;
        }

        if (! isset($releases[$version])) {
            $this->error('Unsupported release. Supported: '.implode(', ', array_keys($releases)));

            return self::INVALID;
        }

        if (! $dryRun && ! $this->lock()) {
            $this->error('Another import is running.');

            return self::EXIT_ALREADY_RUNNING;
        }

        try {
            try {
                $directory = preg_match('~\A([A-Za-z]:)?[/\\\\]~', $path) === 1 ? $path : base_path($path);
                $records = $mapper->map(UsdaDataset::open($directory, $releases[$version]['files']));
            } catch (UsdaDatasetError $e) {
                $this->error($e->getMessage());
                $this->line('Nothing was written.');

                return self::INVALID;
            }

            $order = array_map(fn (array $release): string => $release['released'], $releases);

            return $this->import($records, $writer, $version, $order, $dryRun);
        } finally {
            if (! $dryRun) {
                DB::select('SELECT pg_advisory_unlock(hashtext(?))', [self::LOCK_KEY]);
            }
        }
    }

    private function lock(): bool
    {
        return (bool) DB::selectOne('SELECT pg_try_advisory_lock(hashtext(?)) AS locked', [self::LOCK_KEY])->locked;
    }

    /**
     * @param  list<UsdaRecord>  $records
     * @param  array<string, string>  $order
     */
    private function import(array $records, UsdaCatalogWriter $writer, string $version, array $order, bool $dryRun): int
    {
        $counts = [
            ImportOutcome::CREATED => 0,
            ImportOutcome::UPDATED => 0,
            ImportOutcome::UNCHANGED => 0,
            ImportOutcome::SKIPPED => 0,
            'invalid' => 0,
        ];
        $manualProtected = 0;
        $incomplete = 0;
        $errors = [];
        $failure = null;
        $startedAt = microtime(true);

        foreach ($records as $record) {
            if ($record->error !== null) {
                $counts['invalid']++;
                $errors[] = [$record->externalId, $record->error];

                continue;
            }

            try {
                $outcome = $writer->write($record, $version, $order, $dryRun);
            } catch (Throwable $e) {
                // Infrastructure problems are not record errors: stop here.
                $failure = [$record->externalId, $e];

                break;
            }

            $counts[$outcome->category]++;
            $manualProtected += $outcome->manualProtected ? 1 : 0;
            $nutrition = new IngredientNutrition($record->nutrition);
            $incomplete += NutritionStatus::fromNutrition($nutrition) === NutritionStatus::Complete ? 0 : 1;
        }

        $this->line($dryRun ? 'Dry run - nothing was written.' : 'Import summary');
        $this->line('Release: '.$version);
        $this->line('Products in dataset: '.count($records));

        foreach ($counts as $category => $count) {
            $this->line(ucfirst($category).': '.$count);
        }

        $this->line('Manual nutrition protected: '.$manualProtected);
        $this->line('Incomplete nutrition: '.$incomplete);
        $this->line(sprintf('Time: %.1f s', microtime(true) - $startedAt));

        foreach (array_slice($errors, 0, self::MAX_LISTED_ERRORS) as [$externalId, $reason]) {
            $this->line("Rejected fdc_id {$externalId}: {$reason}");
        }

        if (count($errors) > self::MAX_LISTED_ERRORS) {
            $this->line('... and '.(count($errors) - self::MAX_LISTED_ERRORS).' more rejected records.');
        }

        if ($failure !== null) {
            [$externalId, $e] = $failure;
            // The message of a query exception contains SQL, so only the code is shown.
            $reason = $e instanceof QueryException ? 'SQLSTATE '.$e->getCode() : $e::class;
            $this->error("Import stopped at fdc_id {$externalId}: {$reason}. Run it again to finish.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
