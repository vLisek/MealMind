<?php

namespace App\Console\Commands;

use App\Exceptions\TheMealDbException;
use App\Services\ThemealDb\CountableIngredients;
use App\Services\ThemealDb\IngredientMatcher;
use App\Services\ThemealDb\MealBatch;
use App\Services\ThemealDb\MealData;
use App\Services\ThemealDb\MeasureParser;
use App\Services\ThemealDb\MeasureStatus;
use App\Services\ThemealDb\RecipeImageImporter;
use App\Services\ThemealDb\RecipeImporter;
use App\Services\ThemealDb\TheMealDbClient;
use Database\Seeders\RecipeCategorySeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Controlled bulk import of the shared catalog (#52). It reads recipes by their
 * first letter or digit, or one by one by id, with a pause between requests.
 *
 * Exit codes: 0 finished (rejected records are listed), 1 a request or a write
 * failed (the rest was imported), 2 invalid options, 3 another import runs.
 */
class ImportThemealdbRecipes extends Command
{
    public const EXIT_ALREADY_RUNNING = 3;

    public const LOCK_KEY = 'mealmind:recipes:import-themealdb';

    private const CHARACTERS = 'abcdefghijklmnopqrstuvwxyz0123456789';

    private const ATTEMPTS = 3;

    private const MAX_LISTED_PROBLEMS = 20;

    protected $signature = 'recipes:import-themealdb
        {--all : Import every recipe the free API lists}
        {--letter=* : First letters or digits to import}
        {--id=* : TheMealDB recipe ids to import}
        {--limit= : Stop after this many recipes}
        {--refresh : Overwrite existing catalog recipes with source data (user copies stay)}
        {--no-images : Do not download pictures}
        {--dry-run : Fetch and analyse without writing anything}
        {--delay=500 : Pause between API requests in milliseconds}';

    protected $description = 'Import TheMealDB recipes into the shared public catalog';

    /** @var array<string, int> */
    private array $totals = [
        'created' => 0, 'updated' => 0, 'existing' => 0, 'new' => 0,
        'rejected' => 0, 'failed' => 0, 'images' => 0, 'without_image' => 0,
        'ingredients' => 0, 'matched' => 0, 'quantities' => 0,
    ];

    /** @var list<string> */
    private array $problems = [];

    public function handle(
        TheMealDbClient $client,
        RecipeImporter $importer,
        RecipeImageImporter $images,
        IngredientMatcher $matcher,
        MeasureParser $measures,
        CountableIngredients $countable,
    ): int {
        $ids = array_values(array_unique((array) $this->option('id')));
        $letters = array_map(strtolower(...), (array) $this->option('letter'));
        $limit = $this->option('limit');

        if ($limit !== null && (! ctype_digit((string) $limit) || (int) $limit < 1)) {
            return $this->invalid('--limit must be a positive integer.');
        }

        foreach ($ids as $id) {
            if (preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1) {
                return $this->invalid('--id must be a TheMealDB numeric id.');
            }
        }

        foreach ($letters as $letter) {
            if (strlen($letter) !== 1 || ! str_contains(self::CHARACTERS, $letter)) {
                return $this->invalid('--letter must be a single letter or digit.');
            }
        }

        if ($ids === [] && $letters === [] && ! $this->option('all') && $limit === null) {
            return $this->invalid('Choose what to import: --all, --letter, --id or --limit.');
        }

        if ($ids !== [] && ($letters !== [] || $this->option('all'))) {
            return $this->invalid('--id cannot be combined with --all or --letter.');
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun && ! DB::selectOne('SELECT pg_try_advisory_lock(hashtext(?)) AS locked', [self::LOCK_KEY])->locked) {
            $this->error('Another import is running.');

            return self::EXIT_ALREADY_RUNNING;
        }

        try {
            if (! $dryRun) {
                // Idempotent dictionaries that the mapping depends on.
                $this->callSilently('db:seed', ['--class' => UnitSeeder::class, '--force' => true]);
                $this->callSilently('db:seed', ['--class' => RecipeCategorySeeder::class, '--force' => true]);
            }

            $remaining = $limit === null ? PHP_INT_MAX : (int) $limit;
            $sources = $ids !== [] ? $ids : ($letters !== [] ? array_unique($letters) : str_split(self::CHARACTERS));

            foreach (array_values($sources) as $index => $source) {
                if ($remaining <= 0) {
                    break;
                }

                if ($index > 0) {
                    Sleep::for(max(0, (int) $this->option('delay')))->milliseconds();
                }

                $batch = $this->fetch($client, (string) $source, $ids !== []);

                foreach (array_slice($batch->meals, 0, $remaining) as $meal) {
                    $remaining--;
                    $this->process($meal, $importer, $images, $matcher, $measures, $countable, $dryRun);
                }
            }

            $this->report($dryRun);

            return $this->totals['failed'] > 0 ? self::FAILURE : self::SUCCESS;
        } finally {
            if (! $dryRun) {
                DB::select('SELECT pg_advisory_unlock(hashtext(?))', [self::LOCK_KEY]);
            }
        }
    }

    private function fetch(TheMealDbClient $client, string $source, bool $byId): MealBatch
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                if (! $byId) {
                    $batch = $client->listByFirstCharacter($source);
                } else {
                    $meal = $client->lookup($source);
                    $batch = new MealBatch(
                        $meal === null ? [] : [$meal],
                        $meal === null ? ["Recipe {$source} does not exist."] : [],
                    );
                }

                $this->totals['rejected'] += count($batch->rejected);
                array_push($this->problems, ...$batch->rejected);

                return $batch;
            } catch (TheMealDbException $e) {
                // A rejected single record is not worth retrying.
                if ($e->errorCode === 'invalid_source_data') {
                    $this->totals['rejected']++;
                    $this->problems[] = $e->getMessage();

                    return new MealBatch([], []);
                }

                if (! $e->retryable || $attempt >= self::ATTEMPTS) {
                    $this->totals['failed']++;
                    $this->problems[] = "Request for [{$source}]: {$e->getMessage()}";

                    return new MealBatch([], []);
                }

                Sleep::for($attempt * 2)->seconds();
            }
        }
    }

    private function process(
        MealData $meal,
        RecipeImporter $importer,
        RecipeImageImporter $images,
        IngredientMatcher $matcher,
        MeasureParser $measures,
        CountableIngredients $countable,
        bool $dryRun,
    ): void {
        $refresh = (bool) $this->option('refresh');

        foreach ($meal->ingredients as $row) {
            $this->totals['ingredients']++;
            $ingredientId = $matcher->match($row['name']);
            $measure = $measures->parse($row['measure'], $countable->includes($row['name'], $ingredientId));
            $this->totals['matched'] += $ingredientId === null ? 0 : 1;
            $this->totals['quantities'] += $measure->status === MeasureStatus::Parsed ? 1 : 0;
        }

        if ($dryRun) {
            $this->totals[$importer->findCatalog($meal->externalId) === null ? 'new' : 'existing']++;

            return;
        }

        try {
            $result = $importer->import($meal, $refresh);
            $this->totals[$result['outcome']]++;

            if (! $this->option('no-images') && $images->enabled()) {
                $stored = $images->attach($result['recipe'], $result['outcome'] === RecipeImporter::UPDATED);
                $this->totals[$stored ? 'images' : 'without_image']++;
            }
        } catch (Throwable $e) {
            report($e);
            $this->totals['failed']++;
            $this->problems[] = "Recipe {$meal->externalId}: not saved (".class_basename($e).').';
        }
    }

    private function report(bool $dryRun): void
    {
        $lines = $dryRun
            ? ['Dry run, nothing was written.', "New: {$this->totals['new']}", "Already imported: {$this->totals['existing']}"]
            : [
                "Created: {$this->totals['created']}",
                "Updated: {$this->totals['updated']}",
                "Unchanged: {$this->totals['existing']}",
                "With picture: {$this->totals['images']}",
                "Without picture: {$this->totals['without_image']}",
            ];

        array_push(
            $lines,
            "Rejected: {$this->totals['rejected']}",
            "Failed: {$this->totals['failed']}",
            "Ingredients matched to products: {$this->totals['matched']} of {$this->totals['ingredients']}",
            "Measures parsed: {$this->totals['quantities']} of {$this->totals['ingredients']}",
        );

        foreach ($lines as $line) {
            $this->line($line);
        }

        foreach (array_slice($this->problems, 0, self::MAX_LISTED_PROBLEMS) as $problem) {
            $this->warn($problem);
        }

        if (count($this->problems) > self::MAX_LISTED_PROBLEMS) {
            $this->warn('... and '.(count($this->problems) - self::MAX_LISTED_PROBLEMS).' more.');
        }
    }

    private function invalid(string $message): int
    {
        $this->error($message);

        return self::INVALID;
    }
}
