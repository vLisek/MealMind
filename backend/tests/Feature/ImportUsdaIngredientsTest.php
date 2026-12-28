<?php

namespace Tests\Feature;

use App\Console\Commands\ImportUsdaIngredients;
use App\Enums\DietaryPropertyStatus;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ImportUsdaIngredientsTest extends TestCase
{
    use RefreshDatabase;

    private const VERSION = 'test-1';

    private const NEXT_VERSION = 'test-2';

    private const NUTRIENTS = [
        ['1008', 'Energy', 'KCAL'],
        ['1003', 'Protein', 'G'],
        ['1005', 'Carbohydrate, by difference', 'G'],
        ['1004', 'Total lipid (fat)', 'G'],
        ['1062', 'Energy', 'kJ'],
    ];

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir().'/usda-test-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);

        parent::tearDown();
    }

    public function test_complete_partial_and_zero_values_are_mapped_per_100_g(): void
    {
        $this->dataset(
            foods: ['100' => 'Butter, salted', '200' => 'Water', '300' => 'Partial food'],
            nutrients: [
                '100' => ['1008' => '717', '1003' => '0.85', '1005' => '0.06', '1004' => '81.11', '1062' => '2999'],
                '200' => ['1008' => '0', '1003' => '0', '1005' => '0', '1004' => '0'],
                // Empty amount and missing rows both mean "no data".
                '300' => ['1008' => '', '1003' => '5'],
            ],
        );

        [$code, $output] = $this->runImport();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Created: 3', $output);
        $this->assertStringContainsString('Incomplete nutrition: 1', $output);

        $butter = $this->product('100');
        $this->assertSame('Butter, salted', $butter->name);
        $this->assertSame('butter, salted', $butter->normalized_name);
        $this->assertTrue($butter->is_active);
        $this->assertNull($butter->density_g_per_ml);
        $this->assertSame(
            ['717.0000', '0.8500', '0.0600', '81.1100'],
            $this->values($butter),
        );
        $this->assertSame(['0.0000', '0.0000', '0.0000', '0.0000'], $this->values($this->product('200')));
        $this->assertSame([null, '5.0000', null, null], $this->values($this->product('300')));

        $source = $butter->sources()->sole();
        $this->assertSame('usda_fdc', $source->source);
        $this->assertSame('Butter, salted', $source->source_name);
        $this->assertSame(self::VERSION, $source->source_version);
        $this->assertNull($source->source_updated_at);
        $this->assertNotNull($source->imported_at);
        $this->assertSame($source->id, $butter->nutrition->ingredient_source_id);
        $this->assertSame('usda_fdc', $butter->nutrition->source);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidAmounts(): array
    {
        return [
            'negative' => ['-1', 'protein_g: negative'],
            'NaN' => ['NaN', 'protein_g: not_numeric'],
            'Infinity' => ['Infinity', 'protein_g: not_numeric'],
            'macro above 100 g' => ['100.1', 'protein_g: out_of_range'],
            'too many decimals' => ['1.00001', 'protein_g: too_precise'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_a_record_with_one_wrong_value_is_rejected_as_a_whole(string $amount, string $reason): void
    {
        $this->dataset(
            foods: ['100' => 'Broken', '200' => 'Fine'],
            nutrients: ['100' => ['1008' => '10', '1003' => $amount], '200' => ['1008' => '10']],
        );

        [$code, $output] = $this->runImport();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Created: 1', $output);
        $this->assertStringContainsString('Invalid: 1', $output);
        $this->assertStringContainsString("Rejected fdc_id 100: {$reason}", $output);
        $this->assertSame(1, Ingredient::query()->count());
        $this->assertSame(1, IngredientSource::query()->count());
    }

    public function test_conflicting_duplicates_are_rejected_and_identical_ones_accepted(): void
    {
        $this->dataset(
            foods: ['100' => 'Conflict', '200' => 'Same twice'],
            nutrients: [],
            extraNutrientRows: [
                ['100', '1003', '1'],
                ['100', '1003', '2'],
                ['200', '1003', '1.5'],
                ['200', '1003', '1.50'],
            ],
        );

        [, $output] = $this->runImport();

        $this->assertStringContainsString('Rejected fdc_id 100: protein_g: conflicting duplicate values', $output);
        $this->assertSame([null, '1.5000', null, null], $this->values($this->product('200')));
        $this->assertSame(1, Ingredient::query()->count());
    }

    public function test_unusable_names_are_rejected(): void
    {
        $this->dataset(foods: ['100' => "  \u{00A0} ", '200' => str_repeat('a', 256)], nutrients: []);

        [, $output] = $this->runImport();

        $this->assertStringContainsString('Rejected fdc_id 100: description: empty', $output);
        $this->assertStringContainsString('Rejected fdc_id 200: description: longer than 255 characters', $output);
        $this->assertSame(0, Ingredient::query()->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function structuralProblems(): array
    {
        return [
            'missing file' => ['missing-file', 'Missing or unreadable file: food_nutrient.csv'],
            'missing column' => ['missing-column', 'Missing column amount in food_nutrient.csv'],
            'wrong unit' => ['wrong-unit', 'nutrient 1008 must be defined with unit KCAL'],
            'another dataset' => ['data-type', 'the dataset is not SR Legacy'],
            'changed file' => ['checksum', 'Checksum of food.csv does not match'],
            'unknown release' => ['unknown-release', 'Unsupported release'],
            'broken row' => ['broken-row', 'Wrong number of fields in food_nutrient.csv'],
        ];
    }

    #[DataProvider('structuralProblems')]
    public function test_a_structural_error_stops_before_any_write(string $problem, string $message): void
    {
        $this->dataset(foods: ['100' => 'Food'], nutrients: ['100' => ['1008' => '1']]);
        $version = self::VERSION;

        match ($problem) {
            'missing-file' => File::delete($this->directory.'/food_nutrient.csv'),
            'missing-column' => $this->writeCsv('food_nutrient.csv', [['fdc_id', 'nutrient_id'], ['100', '1008']]),
            'wrong-unit' => $this->writeCsv('nutrient.csv', [['id', 'name', 'unit_name'], ['1008', 'Energy', 'kJ']]),
            'data-type' => $this->writeCsv('food.csv', [
                ['fdc_id', 'data_type', 'description'],
                ['100', 'branded_food', 'Food'],
            ]),
            'checksum' => File::append($this->directory.'/food.csv', "\n"),
            'unknown-release' => $version = 'sr_legacy_1999-01',
            'broken-row' => File::append($this->directory.'/food_nutrient.csv', "\"1\",\"2\"\n"),
        };

        // Every case except the checksum one must pass the checksum check.
        if (! in_array($problem, ['checksum', 'missing-file'], true)) {
            $this->registerReleases();
        }

        [$code, $output] = $this->runImport($version);

        $this->assertSame(2, $code, $output);
        $this->assertStringContainsString($message, $output);
        $this->assertSame(0, Ingredient::query()->count());
    }

    public function test_missing_options_are_an_error(): void
    {
        $this->assertSame(2, Artisan::call('ingredients:import-usda'));
    }

    public function test_dry_run_predicts_without_writing(): void
    {
        $this->dataset(foods: ['100' => 'Food'], nutrients: ['100' => ['1008' => '1']]);

        [$code, $output] = $this->runImport(dryRun: true);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Dry run - nothing was written.', $output);
        $this->assertStringContainsString('Created: 1', $output);
        $this->assertSame(0, Ingredient::query()->count());
        $this->assertSame(0, IngredientSource::query()->count());
        $this->assertSame(0, IngredientNutrition::query()->count());
    }

    public function test_importing_again_changes_nothing(): void
    {
        $this->dataset(foods: ['100' => 'Food'], nutrients: ['100' => ['1008' => '1', '1003' => '2.5']]);
        $this->runImport();
        $before = $this->snapshot();

        $this->travel(1)->days();
        [, $output] = $this->runImport();

        $this->assertStringContainsString('Unchanged: 1', $output);
        $this->assertStringContainsString('Created: 0', $output);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_products_with_the_same_name_are_not_merged(): void
    {
        $manual = Ingredient::factory()->create(['name' => 'Salt', 'normalized_name' => 'salt']);
        $this->dataset(foods: ['100' => 'Salt', '200' => 'Salt'], nutrients: []);

        $this->runImport();

        $this->assertSame(3, Ingredient::query()->count());
        $this->assertSame(0, $manual->sources()->count());
        $this->assertNull($manual->nutrition);
    }

    public function test_newer_release_updates_source_data_but_keeps_manual_changes(): void
    {
        $this->dataset(
            foods: ['100' => 'Old name', '200' => 'Edited', '300' => 'Cleared'],
            nutrients: ['100' => ['1008' => '10'], '200' => ['1008' => '20'], '300' => ['1008' => '30']],
        );
        $this->runImport();

        $renamed = $this->product('100');
        $renamed->update([
            'name' => 'Masło',
            'normalized_name' => 'maslo',
            'description' => 'Opis administratora',
            'density_g_per_ml' => '0.911',
            'is_active' => false,
        ]);
        $renamed->aliases()->create(['name' => 'Masełko', 'normalized_name' => 'maselko', 'locale' => 'pl']);
        $property = DietaryProperty::factory()->allergen()->create(['code' => 'milk']);
        $assessment = app(IngredientDietaryPropertyWriter::class)->write(
            $renamed->id,
            $property->id,
            DietaryPropertyStatus::MayContain,
            'test:label:100',
            'Synthetic precautionary statement',
        );
        $before = $assessment->refresh()->getAttributes();

        $this->takeOverNutrition($this->product('200'), ['energy_kcal' => '25']);
        $this->takeOverNutrition($this->product('300'), [
            'energy_kcal' => null,
            'protein_g' => null,
            'carbohydrates_g' => null,
            'fat_g' => null,
        ]);

        $this->dataset(
            foods: ['100' => 'New name', '200' => 'Edited', '300' => 'Cleared'],
            nutrients: ['100' => ['1008' => '11'], '200' => ['1008' => '21'], '300' => ['1008' => '31']],
        );
        [, $output] = $this->runImport(self::NEXT_VERSION);

        $this->assertStringContainsString('Updated: 3', $output);
        $this->assertStringContainsString('Manual nutrition protected: 2', $output);

        $renamed = $this->product('100');
        $this->assertSame('Masło', $renamed->name);
        $this->assertSame('maslo', $renamed->normalized_name);
        $this->assertSame('Opis administratora', $renamed->description);
        $this->assertSame('0.911000', $renamed->density_g_per_ml);
        $this->assertFalse($renamed->is_active);
        $this->assertSame(1, $renamed->aliases()->count());
        $this->assertSame('New name', $renamed->sources()->sole()->source_name);
        $this->assertSame('11.0000', $renamed->nutrition->energy_kcal);
        $this->assertSame($before, $renamed->dietaryProperties()->sole()->getAttributes());
        $this->assertFalse($this->product('200')->dietaryProperties()->exists());

        foreach (['200' => '25.0000', '300' => null] as $externalId => $energy) {
            $product = $this->product((string) $externalId);
            $this->assertSame('manual', $product->nutrition->source);
            $this->assertNull($product->nutrition->ingredient_source_id);
            $this->assertSame($energy, $product->nutrition->energy_kcal);
            $this->assertSame(self::NEXT_VERSION, $product->sources()->sole()->source_version);
        }
    }

    public function test_a_value_missing_in_a_newer_release_becomes_unknown_not_zero(): void
    {
        $this->dataset(foods: ['100' => 'Food', '200' => 'Gone'], nutrients: ['100' => ['1003' => '2']]);
        $this->runImport();

        $this->dataset(foods: ['100' => 'Food'], nutrients: []);
        $this->runImport(self::NEXT_VERSION);

        $this->assertNull($this->product('100')->nutrition->protein_g);
        // A product absent from the next file is kept.
        $this->assertSame(2, Ingredient::query()->count());
    }

    public function test_older_release_never_replaces_newer_data(): void
    {
        $this->dataset(foods: ['100' => 'New'], nutrients: ['100' => ['1008' => '2']]);
        $this->runImport(self::NEXT_VERSION);
        $before = $this->snapshot();

        $this->dataset(foods: ['100' => 'Old'], nutrients: ['100' => ['1008' => '1']]);
        [, $output] = $this->runImport(self::VERSION);

        $this->assertStringContainsString('Skipped: 1', $output);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_deleted_product_comes_back_with_a_new_id(): void
    {
        $this->dataset(foods: ['100' => 'Food'], nutrients: []);
        $this->runImport();
        $oldId = $this->product('100')->id;
        $this->product('100')->delete();

        $this->runImport();

        $this->assertNotSame($oldId, $this->product('100')->id);
    }

    public function test_a_failed_write_leaves_no_partial_product_and_a_retry_finishes(): void
    {
        $this->dataset(
            foods: ['100' => 'First', '200' => 'Second', '300' => 'Third'],
            nutrients: ['100' => ['1008' => '1'], '200' => ['1008' => '2'], '300' => ['1008' => '3']],
        );

        $fail = true;
        IngredientNutrition::creating(function (IngredientNutrition $nutrition) use (&$fail): void {
            if ($fail && $nutrition->energy_kcal === '2.0000') {
                throw new RuntimeException('Simulated failure');
            }
        });

        [$code, $output] = $this->runImport();

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('Import stopped at fdc_id 200', $output);
        $this->assertSame(1, Ingredient::query()->count());
        $this->assertSame(1, IngredientSource::query()->count());

        $fail = false;
        [$code, $output] = $this->runImport();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Created: 2', $output);
        $this->assertStringContainsString('Unchanged: 1', $output);
        $this->assertSame(3, IngredientNutrition::query()->count());
    }

    public function test_a_second_import_cannot_run_at_the_same_time(): void
    {
        $this->dataset(foods: ['100' => 'Food'], nutrients: []);
        config(['database.connections.other_import' => config('database.connections.pgsql')]);
        $other = DB::connection('other_import');
        $other->select('SELECT pg_advisory_lock(hashtext(?))', [ImportUsdaIngredients::LOCK_KEY]);

        try {
            [$code] = $this->runImport();
            $this->assertSame(3, $code);
            $this->assertSame(0, Ingredient::query()->count());
        } finally {
            DB::purge('other_import');
        }

        [$code, $output] = $this->runImport();
        $this->assertSame(0, $code, $output);
    }

    /**
     * @param  array<int|string, string>  $foods  fdc_id => description
     * @param  array<int|string, array<int|string, string>>  $nutrients  fdc_id => nutrient id => amount
     * @param  list<array{string, string, string}>  $extraNutrientRows
     */
    private function dataset(array $foods, array $nutrients, array $extraNutrientRows = []): void
    {
        $foodRows = [['fdc_id', 'data_type', 'description', 'publication_date']];

        foreach ($foods as $fdcId => $description) {
            $foodRows[] = [(string) $fdcId, 'sr_legacy_food', $description, '2019-04-01'];
        }

        $nutrientRows = [['id', 'fdc_id', 'nutrient_id', 'amount']];

        foreach ($nutrients as $fdcId => $amounts) {
            foreach ($amounts as $nutrientId => $amount) {
                $nutrientRows[] = ['1', (string) $fdcId, (string) $nutrientId, $amount];
            }
        }

        foreach ($extraNutrientRows as [$fdcId, $nutrientId, $amount]) {
            $nutrientRows[] = ['1', $fdcId, $nutrientId, $amount];
        }

        $this->writeCsv('food.csv', $foodRows);
        $this->writeCsv('food_nutrient.csv', $nutrientRows);
        $this->writeCsv('nutrient.csv', [['id', 'name', 'unit_name'], ...self::NUTRIENTS]);
        $this->registerReleases();
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function writeCsv(string $file, array $rows): void
    {
        $handle = fopen($this->directory.'/'.$file, 'wb');

        foreach ($rows as $row) {
            fputcsv($handle, $row, escape: '');
        }

        fclose($handle);
    }

    /** Registers the current fixture files as both supported releases. */
    private function registerReleases(): void
    {
        $files = [];

        foreach (['food.csv', 'food_nutrient.csv', 'nutrient.csv'] as $file) {
            $path = $this->directory.'/'.$file;
            $files[$file] = is_file($path) ? hash_file('sha256', $path) : '';
        }

        config(['ingredients.usda.releases' => [
            self::VERSION => ['released' => '2018-04', 'files' => $files],
            self::NEXT_VERSION => ['released' => '2019-04', 'files' => $files],
        ]]);
    }

    /**
     * @return array{int, string}
     */
    private function runImport(string $version = self::VERSION, bool $dryRun = false): array
    {
        $code = Artisan::call('ingredients:import-usda', [
            '--path' => $this->directory,
            '--source-version' => $version,
            '--dry-run' => $dryRun,
        ]);

        return [$code, Artisan::output()];
    }

    private function product(string $externalId): Ingredient
    {
        return IngredientSource::query()
            ->where('source', 'usda_fdc')
            ->where('external_id', $externalId)
            ->sole()
            ->ingredient;
    }

    /**
     * @return list<string|null>
     */
    private function values(Ingredient $ingredient): array
    {
        $nutrition = $ingredient->nutrition()->sole();

        return [$nutrition->energy_kcal, $nutrition->protein_g, $nutrition->carbohydrates_g, $nutrition->fat_g];
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function takeOverNutrition(Ingredient $ingredient, array $values): void
    {
        $nutrition = $ingredient->nutrition;
        $nutrition->fill($values);
        $nutrition->source = 'manual';
        $nutrition->ingredient_source_id = null;
        $nutrition->save();
    }

    private function snapshot(): string
    {
        return json_encode([
            DB::table('ingredients')->orderBy('id')->get(),
            DB::table('ingredient_sources')->orderBy('id')->get(),
            DB::table('ingredient_nutrition')->orderBy('ingredient_id')->get(),
        ]);
    }
}
