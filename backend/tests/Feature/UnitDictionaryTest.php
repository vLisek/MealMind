<?php

namespace Tests\Feature;

use App\Enums\MeasurementSystem;
use App\Enums\UnitDimension;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Models\UnitAlias;
use App\Services\Units\UnitDictionary;
use App\Services\Units\UnitResolver;
use Database\Seeders\RecipesDataTestSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class UnitDictionaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_repeatable(): void
    {
        $this->seed(UnitSeeder::class);

        $units = Unit::query()->orderBy('id')->get()->toArray();
        $aliases = UnitAlias::query()->orderBy('id')->get()->toArray();

        $this->travel(1)->minutes();
        $this->seed(UnitSeeder::class);

        $this->assertSame($units, Unit::query()->orderBy('id')->get()->toArray());
        $this->assertSame($aliases, UnitAlias::query()->orderBy('id')->get()->toArray());
        $this->assertCount(count(UnitDictionary::definitions()), $units);
    }

    public function test_base_units_and_kitchen_measures(): void
    {
        $this->seed(UnitSeeder::class);

        $this->assertSame(
            ['g' => 'mass', 'ml' => 'volume', 'piece' => 'count'],
            Unit::query()->where('is_base', true)->orderBy('code')->get()
                ->mapWithKeys(fn (Unit $unit): array => [$unit->code => $unit->dimension->value])->all(),
        );

        $factors = Unit::query()->pluck('conversion_factor', 'code');
        $this->assertSame('5.000000000', $factors['tsp']);
        $this->assertSame('15.000000000', $factors['tbsp']);
        $this->assertSame('250.000000000', $factors['cup_metric']);
        $this->assertSame('236.588236500', $factors['cup_us']);

        foreach (['teacup', 'pinch', 'clove', 'slice', 'package', 'can', 'bunch', 'handful'] as $code) {
            $this->assertNull($factors[$code], $code);
        }
    }

    public function test_seeder_keeps_edited_names_and_deactivation(): void
    {
        $this->seed(UnitSeeder::class);
        Unit::query()->where('code', 'can')->update(['name' => 'Konserwa', 'is_active' => false]);

        $this->seed(UnitSeeder::class);

        $can = Unit::query()->where('code', 'can')->firstOrFail();
        $this->assertSame('Konserwa', $can->name);
        $this->assertFalse($can->is_active);
    }

    public function test_seeder_stops_on_a_conflicting_factor_and_writes_nothing(): void
    {
        Unit::factory()->create(['code' => 'kg', 'dimension' => UnitDimension::Mass, 'conversion_factor' => '900']);

        try {
            $this->seed(UnitSeeder::class);
            $this->fail('A conflicting factor must stop the seeder.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('[kg]', $exception->getMessage());
        }

        $this->assertDatabaseCount('units', 1);
        $this->assertDatabaseCount('unit_aliases', 0);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unambiguousLabels(): array
    {
        return [
            'symbol' => ['kg', 'kg'],
            'polish plural' => ['gramów', 'g'],
            'without polish letters' => ['lyzka', 'tbsp'],
            'teaspoon in polish' => ['Łyżeczki', 'tsp'],
            'glass' => ['szklanka', 'cup_metric'],
            'trailing dot and spaces' => ["  Szt.\u{00A0}", 'piece'],
            'english' => ['Pounds', 'lb'],
            'dotted two words' => ['US fl. oz.', 'fl_oz_us'],
            'deko' => ['deko', 'dag'],
        ];
    }

    #[DataProvider('unambiguousLabels')]
    public function test_resolves_unambiguous_labels(string $label, string $code): void
    {
        $this->seed(UnitSeeder::class);

        $resolution = app(UnitResolver::class)->resolve($label);

        $this->assertTrue($resolution->isResolved());
        $this->assertSame($code, $resolution->unit->code);
    }

    /**
     * @return array<string, array{string, list<string>, MeasurementSystem, string}>
     */
    public static function ambiguousLabels(): array
    {
        return [
            'tsp' => ['tsp', ['tsp', 'tsp_us'], MeasurementSystem::UsCustomary, 'tsp_us'],
            'tbsp' => ['Tbsp.', ['tbsp', 'tbsp_us'], MeasurementSystem::Metric, 'tbsp'],
            'cup' => ['cup', ['cup_metric', 'cup_us'], MeasurementSystem::UsCustomary, 'cup_us'],
            'fl oz' => ['fl oz', ['fl_oz_us', 'fl_oz_imp'], MeasurementSystem::Imperial, 'fl_oz_imp'],
        ];
    }

    /**
     * @param  list<string>  $candidates
     */
    #[DataProvider('ambiguousLabels')]
    public function test_ambiguous_labels_need_a_measurement_system(
        string $label,
        array $candidates,
        MeasurementSystem $system,
        string $expected,
    ): void {
        $this->seed(UnitSeeder::class);
        $resolver = app(UnitResolver::class);

        $without = $resolver->resolve($label);
        $this->assertTrue($without->isAmbiguous());
        $this->assertNull($without->unit);
        $this->assertSame($candidates, array_column($without->candidates, 'code'));

        $this->assertSame($expected, $resolver->resolve($label, $system)->unit?->code);
    }

    public function test_a_system_without_a_candidate_does_not_guess(): void
    {
        $this->seed(UnitSeeder::class);

        $this->assertTrue(app(UnitResolver::class)->resolve('cup', MeasurementSystem::Imperial)->isAmbiguous());
    }

    public function test_deactivating_a_unit_does_not_decide_an_ambiguous_label(): void
    {
        $this->seed(UnitSeeder::class);
        Unit::query()->where('code', 'cup_metric')->update(['is_active' => false]);
        $resolver = app(UnitResolver::class);

        foreach ([null, MeasurementSystem::Metric] as $system) {
            $resolution = $resolver->resolve('cup', $system);

            $this->assertTrue($resolution->isAmbiguous());
            $this->assertSame(['cup_us'], array_column($resolution->candidates, 'code'));
        }

        $this->assertSame('cup_us', $resolver->resolve('cup', MeasurementSystem::UsCustomary)->unit?->code);
    }

    public function test_unknown_blank_and_inactive_labels_are_not_resolved(): void
    {
        $this->seed(UnitSeeder::class);
        Unit::query()->where('code', 'can')->update(['is_active' => false]);
        $resolver = app(UnitResolver::class);

        foreach (['', "  \u{200B} ", '...', 'wiadro', 'tsp_us', 'puszka'] as $label) {
            $this->assertTrue($resolver->resolve($label)->isUnknown(), $label);
        }
    }

    public function test_recipe_test_data_is_normalized_within_the_same_dimension(): void
    {
        $this->seed(RecipesDataTestSeeder::class);

        $rows = RecipeIngredient::query()->whereNotNull('normalized_unit_id')->with(['unit', 'normalizedUnit'])->get();

        $this->assertNotEmpty($rows);

        foreach ($rows as $row) {
            $this->assertSame($row->unit->dimension, $row->normalizedUnit->dimension);
            $this->assertTrue($row->normalizedUnit->is_base);
        }
    }
}
