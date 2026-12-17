<?php

namespace Tests\Feature;

use App\Enums\ConversionFactorType;
use App\Enums\ConversionFailure;
use App\Enums\ConversionStatus;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Exceptions\Units\InvalidUnitConversionDefinition;
use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Unit;
use App\Services\Units\ConversionResult;
use App\Services\Units\UnitConversionService;
use Brick\Math\BigRational;
use Database\Seeders\UnitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class UnitConversionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UnitSeeder::class);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function standardConversions(): array
    {
        return [
            'kg to g' => ['1.5', 'kg', 'g', '1500.000000'],
            'g to kg' => ['250', 'g', 'kg', '0.250000'],
            'mg to g' => ['500', 'mg', 'g', '0.500000'],
            'dag to g' => ['25', 'dag', 'g', '250.000000'],
            'lb to oz' => ['1', 'lb', 'oz', '16.000000'],
            'l to ml' => ['0.75', 'l', 'ml', '750.000000'],
            'tbsp to tsp' => ['1', 'tbsp', 'tsp', '3.000000'],
            'glass to dl' => ['2', 'cup_metric', 'dl', '5.000000'],
            'us cup to ml' => ['1', 'cup_us', 'ml', '236.588237'],
            'dozen to piece' => ['0.5', 'dozen', 'piece', '6.000000'],
            'piece to dozen' => ['1', 'piece', 'dozen', '0.083333'],
            'zero stays zero' => ['0', 'kg', 'g', '0.000000'],
            'same unit without factor' => ['2', 'pinch', 'pinch', '2.000000'],
        ];
    }

    #[DataProvider('standardConversions')]
    public function test_converts_within_a_dimension_without_a_product(
        string $quantity,
        string $from,
        string $to,
        string $expected,
    ): void {
        $result = $this->convert($quantity, $from, $to);

        $this->assertSame(ConversionStatus::Converted, $result->status);
        $this->assertSame($expected, $result->quantity);
        $this->assertNull($result->failure);
        $this->assertSame($quantity, $result->sourceQuantity);
        $this->assertSame($from, $result->sourceUnit->code);
        $this->assertSame($to, $result->targetUnit->code);
    }

    public function test_exact_value_survives_and_chains_without_rounding(): void
    {
        $third = $this->convert('1', 'piece', 'dozen');
        $third = $this->service()->convert($third->exact, $this->unit('dozen'), $this->unit('piece'));

        $this->assertSame('1.000000', $third->quantity);
        $this->assertTrue($third->exact->isEqualTo(1));
    }

    public function test_rounds_half_up_like_postgresql(): void
    {
        $result = $this->convert('0.0005', 'mg', 'g');
        $database = DB::selectOne('select 0.0000005::numeric(14,6)::text as value')->value;

        $this->assertSame('0.000001', $result->quantity);
        $this->assertSame($database, $result->quantity);
        $this->assertTrue($result->exact->isEqualTo(BigRational::of('0.0000005')));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function unrepresentableResults(): array
    {
        return [
            'rounds to zero' => ['0.0004', 'mg', 'g'],
            'too large' => ['99999999', 'kg', 'g'],
        ];
    }

    #[DataProvider('unrepresentableResults')]
    public function test_unrepresentable_results_are_not_zero(string $quantity, string $from, string $to): void
    {
        $this->assertFails(ConversionFailure::ResultOutOfRange, $this->convert($quantity, $from, $to));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidQuantities(): array
    {
        return [
            'negative' => ['-1'],
            'text' => ['abc'],
            'comma' => ['1,5'],
            'exponent' => ['1e3'],
            'empty' => [''],
            'spaces' => [' 1 '],
            'too precise' => ['1.0000001'],
            'too large' => ['100000000'],
        ];
    }

    #[DataProvider('invalidQuantities')]
    public function test_invalid_quantity_is_an_exception_not_a_result(string $quantity): void
    {
        $this->expectException(InvalidDecimalValue::class);

        $this->convert($quantity, 'g', 'kg');
    }

    public function test_missing_inputs_and_dimensions_have_their_own_reasons(): void
    {
        $service = $this->service();

        $this->assertFails(ConversionFailure::MissingQuantity, $service->convert(null, $this->unit('g'), $this->unit('kg')));
        $this->assertFails(ConversionFailure::MissingUnit, $service->convert('1', null, $this->unit('g')));
        $this->assertFails(ConversionFailure::IncompatibleUnits, $this->convert('1', 'ml', 'g'));
        $this->assertFails(ConversionFailure::MissingIngredient, $this->convert('1', 'clove', 'piece'));
    }

    public function test_density_links_mass_and_volume_and_is_never_assumed(): void
    {
        $water = Ingredient::factory()->create(['density_g_per_ml' => null]);
        $oil = Ingredient::factory()->create(['density_g_per_ml' => '0.92']);

        $this->assertFails(ConversionFailure::MissingDensity, $this->convert('100', 'ml', 'g', $water));
        $this->assertFails(ConversionFailure::MissingDensity, $this->convert('100', 'g', 'ml', $water));
        $this->assertSame('92.000000', $this->convert('100', 'ml', 'g', $oil)->quantity);
        $this->assertSame('108.695652', $this->convert('100', 'g', 'ml', $oil)->quantity);
        $this->assertSame('13.800000', $this->convert('1', 'tbsp', 'g', $oil)->quantity);
        $this->assertContains(
            ConversionFactorType::ProductDensity,
            array_column($this->convert('1', 'l', 'kg', $oil)->factors, 'type'),
        );
    }

    public function test_product_conversion_of_the_unit_beats_density(): void
    {
        $oil = Ingredient::factory()->create(['density_g_per_ml' => '0.92']);
        $this->define($oil, 'tbsp', grams: '14');

        $grams = $this->convert('2', 'tbsp', 'g', $oil);

        $this->assertSame('28.000000', $grams->quantity);
        $this->assertSame(
            ['product_grams_per_unit', 'unit_standard'],
            array_map(fn ($factor): string => $factor->type->value, $grams->factors),
        );
        // The standard spoon volume is not affected by the product weight.
        $this->assertSame('15.000000', $this->convert('1', 'tbsp', 'ml', $oil)->quantity);
        // Three teaspoons have no own entry, so density applies to them.
        $this->assertSame('13.800000', $this->convert('3', 'tsp', 'g', $oil)->quantity);
    }

    public function test_count_units_use_only_this_products_data(): void
    {
        $egg = Ingredient::factory()->create();
        $other = Ingredient::factory()->create();
        $this->define($egg, 'piece', grams: '55', source: 'measured');

        $result = $this->convert('3', 'piece', 'g', $egg);

        $this->assertSame('165.000000', $result->quantity);
        $this->assertSame('measured', $result->factors[0]->source);
        $this->assertSame('2.000000', $this->convert('110', 'g', 'piece', $egg)->quantity);
        $this->assertSame('1.320000', $this->convert('2', 'dozen', 'kg', $egg)->quantity);
        $this->assertFails(ConversionFailure::MissingUnitConversion, $this->convert('1', 'piece', 'g', $other));
        $this->assertFails(ConversionFailure::MissingDensity, $this->convert('1', 'piece', 'ml', $egg));
        $this->assertFails(ConversionFailure::MissingUnitConversion, $this->convert('1', 'clove', 'g', $egg));
    }

    public function test_milliliters_per_unit_reach_grams_only_through_density(): void
    {
        $sauce = Ingredient::factory()->create();
        $this->define($sauce, 'can', milliliters: '400');

        $this->assertSame('800.000000', $this->convert('2', 'can', 'ml', $sauce)->quantity);
        $this->assertFails(ConversionFailure::MissingDensity, $this->convert('1', 'can', 'g', $sauce));

        $sauce->update(['density_g_per_ml' => '1.1']);

        $this->assertSame('440.000000', $this->convert('1', 'can', 'g', $sauce->fresh())->quantity);
    }

    public function test_bridges_two_units_without_a_standard_factor(): void
    {
        $garlic = Ingredient::factory()->create();
        $this->define($garlic, 'clove', grams: '5');
        $this->define($garlic, 'piece', grams: '40');

        $this->assertSame('8.000000', $this->convert('1', 'piece', 'clove', $garlic)->quantity);
    }

    public function test_to_grams_converts_to_the_base_mass_unit(): void
    {
        $result = $this->service()->toGrams('0.2', $this->unit('kg'));

        $this->assertSame('200.000000', $result->quantity);
        $this->assertSame('g', $result->targetUnit->code);
    }

    public function test_definitions_overriding_a_standard_factor_are_rejected_on_save(): void
    {
        $ingredient = Ingredient::factory()->create();

        foreach ([['kg', '900', null], ['ml', null, '2'], ['cup_us', '200', '200']] as [$code, $grams, $milliliters]) {
            try {
                $this->define($ingredient, $code, grams: $grams, milliliters: $milliliters);
                $this->fail("Definition for [{$code}] must be rejected.");
            } catch (InvalidUnitConversionDefinition $exception) {
                $this->assertSame($code, $exception->unitCode);
            }
        }

        $this->assertDatabaseCount('ingredient_unit_conversions', 0);
        // Cross-dimension data for a standard unit is allowed.
        $this->define($ingredient, 'kg', milliliters: '1100');
        $this->assertDatabaseCount('ingredient_unit_conversions', 1);
    }

    public function test_an_overriding_row_written_around_the_model_is_ignored_and_logged(): void
    {
        Log::spy();
        $oil = Ingredient::factory()->create(['density_g_per_ml' => '0.9']);
        DB::table('ingredient_unit_conversions')->insert([
            'ingredient_id' => $oil->id,
            'unit_id' => $this->unit('kg')->id,
            'grams_per_unit' => '900',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame('1111.111111', $this->convert('1', 'kg', 'ml', $oil)->quantity);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_a_missing_dictionary_is_a_server_error_not_a_missing_resource(): void
    {
        $gram = $this->unit('g');
        DB::table('units')->where('is_base', true)->update(['is_base' => false]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('UnitSeeder');

        $this->service()->toGrams('1', $gram);
    }

    private function service(): UnitConversionService
    {
        return app(UnitConversionService::class);
    }

    private function unit(string $code): Unit
    {
        return Unit::query()->where('code', $code)->firstOrFail();
    }

    private function convert(string $quantity, string $from, string $to, ?Ingredient $ingredient = null): ConversionResult
    {
        return $this->service()->convert($quantity, $this->unit($from), $this->unit($to), $ingredient?->fresh());
    }

    private function define(
        Ingredient $ingredient,
        string $code,
        ?string $grams = null,
        ?string $milliliters = null,
        ?string $source = null,
    ): IngredientUnitConversion {
        $conversion = new IngredientUnitConversion([
            'grams_per_unit' => $grams,
            'milliliters_per_unit' => $milliliters,
            'source' => $source,
        ]);
        $conversion->ingredient()->associate($ingredient);
        $conversion->unit()->associate($this->unit($code));
        $conversion->save();

        return $conversion;
    }

    private function assertFails(ConversionFailure $reason, ConversionResult $result): void
    {
        $this->assertSame(ConversionStatus::Unconvertible, $result->status);
        $this->assertSame($reason, $result->failure);
        $this->assertNull($result->quantity);
        $this->assertNull($result->exact);
    }
}
