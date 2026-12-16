<?php

namespace Tests\Feature;

use App\Enums\UnitDimension;
use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Models\UnitAlias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class UnitsAndConversionsTest extends TestCase
{
    use AssertsDatabaseRejections, RefreshDatabase;

    public function test_base_and_derived_units_across_all_dimensions(): void
    {
        $gram = Unit::factory()->base(UnitDimension::Mass)->create();
        $ml = Unit::factory()->base(UnitDimension::Volume)->create();
        $piece = Unit::factory()->base(UnitDimension::Count)->create();
        $pinch = Unit::factory()->mass()->withoutConversionFactor()->create([
            'code' => 'pinch',
            'name' => 'Szczypta',
            'symbol' => 'szczypta',
        ]);

        $this->assertSame(UnitDimension::Mass, $gram->fresh()->dimension);
        $this->assertSame('1.000000000', $gram->fresh()->conversion_factor);
        $this->assertSame(UnitDimension::Volume, $ml->fresh()->dimension);
        $this->assertSame(UnitDimension::Count, $piece->fresh()->dimension);
        $this->assertNull($pinch->fresh()->conversion_factor);
    }

    public function test_unit_constraints_reject_invalid_dimensions_duplicates_and_bad_factors(): void
    {
        Unit::factory()->base(UnitDimension::Mass)->create();

        $this->assertDatabaseRejects(function (): void {
            DB::table('units')->insert([
                'code' => 'invalid_dim',
                'name' => 'Invalid',
                'symbol' => 'inv',
                'dimension' => 'temperature',
                'conversion_factor' => '1',
                'is_base' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Unknown unit dimension must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('units')->insert([
                'code' => 'g',
                'name' => 'Duplicate Gram',
                'symbol' => 'g',
                'dimension' => 'mass',
                'conversion_factor' => '1',
                'is_base' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate unit code must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('units')->insert([
                'code' => 'g2',
                'name' => 'Second Base Mass',
                'symbol' => 'g2',
                'dimension' => 'mass',
                'conversion_factor' => '1',
                'is_base' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Second base unit in the same dimension must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('units')->insert([
                'code' => 'bad_base_null',
                'name' => 'Base With Null Factor',
                'symbol' => 'bbn',
                'dimension' => 'volume',
                'conversion_factor' => null,
                'is_base' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Base unit with NULL conversion_factor must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('units')->insert([
                'code' => 'bad_base_factor',
                'name' => 'Base With Factor 10',
                'symbol' => 'bbf',
                'dimension' => 'volume',
                'conversion_factor' => '10',
                'is_base' => true,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Base unit with conversion_factor != 1 must be rejected.');

        $badFactors = [
            '0' => self::SQLSTATE_CHECK_VIOLATION,
            '-5' => self::SQLSTATE_CHECK_VIOLATION,
            'NaN' => self::SQLSTATE_CHECK_VIOLATION,
            'Infinity' => self::SQLSTATE_NUMERIC_VALUE_OUT_OF_RANGE,
        ];

        foreach ($badFactors as $badFactor => $expectedSqlState) {
            $this->assertDatabaseRejects(function () use ($badFactor): void {
                DB::table('units')->insert([
                    'code' => 'bad_factor_'.uniqid(),
                    'name' => 'Bad Factor',
                    'symbol' => 'bf',
                    'dimension' => 'mass',
                    'conversion_factor' => $badFactor,
                    'is_base' => false,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, $expectedSqlState, "Invalid conversion_factor [{$badFactor}] must be rejected.");
        }
    }

    public function test_unit_aliases_allow_shared_symbols_across_units_but_prevent_duplicates_per_unit(): void
    {
        $usCup = Unit::factory()->volume()->create(['code' => 'cup_us']);
        $metricCup = Unit::factory()->volume()->create(['code' => 'cup_metric']);

        $alias1 = UnitAlias::factory()->for($usCup)->create([
            'alias' => 'cup',
            'normalized_alias' => 'cup',
            'locale' => 'en',
        ]);
        $alias2 = UnitAlias::factory()->for($metricCup)->create([
            'alias' => 'cup',
            'normalized_alias' => 'cup',
            'locale' => 'en',
        ]);

        $this->assertSame($usCup->id, $alias1->unit->id);
        $this->assertSame($metricCup->id, $alias2->unit->id);
        $this->assertCount(1, $usCup->aliases);

        $this->assertDatabaseRejects(function () use ($usCup): void {
            DB::table('unit_aliases')->insert([
                'unit_id' => $usCup->id,
                'alias' => 'CUP',
                'normalized_alias' => 'cup',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate normalized_alias for same unit must be rejected.');
    }

    public function test_ingredient_unit_conversions_and_restrict_deletions(): void
    {
        $ingredient = Ingredient::factory()->create();
        $piece = Unit::factory()->base(UnitDimension::Count)->create();
        $gram = Unit::factory()->base(UnitDimension::Mass)->create();
        $spoon = Unit::factory()->volume()->create(['code' => 'tbsp']);

        $conversion = IngredientUnitConversion::factory()
            ->for($ingredient)
            ->for($piece)
            ->gramsOnly('55.000000')
            ->create();

        $this->assertSame('55.000000', $conversion->fresh()->grams_per_unit);
        $this->assertNull($conversion->fresh()->milliliters_per_unit);
        $this->assertSame($ingredient->id, $conversion->ingredient->id);
        $this->assertSame($piece->id, $conversion->unit->id);
        $this->assertCount(1, $piece->ingredientUnitConversions);

        $this->assertDatabaseRejects(function () use ($ingredient, $spoon): void {
            DB::table('ingredient_unit_conversions')->insert([
                'ingredient_id' => $ingredient->id,
                'unit_id' => $spoon->id,
                'grams_per_unit' => null,
                'milliliters_per_unit' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Conversion with both factors NULL must be rejected.');

        $this->assertDatabaseRejects(function () use ($ingredient, $spoon): void {
            DB::table('ingredient_unit_conversions')->insert([
                'ingredient_id' => $ingredient->id,
                'unit_id' => $spoon->id,
                'grams_per_unit' => '0',
                'milliliters_per_unit' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Conversion with zero grams_per_unit must be rejected.');

        $this->assertDatabaseRejects(function () use ($ingredient, $piece): void {
            DB::table('ingredient_unit_conversions')->insert([
                'ingredient_id' => $ingredient->id,
                'unit_id' => $piece->id,
                'grams_per_unit' => '60.000000',
                'milliliters_per_unit' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate (ingredient_id, unit_id) conversion must be rejected.');

        $this->assertDatabaseRejects(function () use ($piece): void {
            DB::table('units')->where('id', $piece->id)->delete();
        }, self::SQLSTATE_RESTRICT_VIOLATION, 'Deleting unit used in ingredient_unit_conversions must be rejected.');

        $recipe = Recipe::factory()->create();
        RecipeIngredient::factory()
            ->for($recipe)
            ->for($ingredient)
            ->create([
                'unit_id' => $spoon->id,
                'normalized_unit_id' => $gram->id,
                'normalized_quantity' => '15.000000',
                'position' => 1,
            ]);

        $this->assertDatabaseRejects(function () use ($spoon): void {
            DB::table('units')->where('id', $spoon->id)->delete();
        }, self::SQLSTATE_RESTRICT_VIOLATION, 'Deleting unit used as recipe_ingredients.unit_id must be rejected.');

        $this->assertDatabaseRejects(function () use ($gram): void {
            DB::table('units')->where('id', $gram->id)->delete();
        }, self::SQLSTATE_RESTRICT_VIOLATION, 'Deleting unit used as recipe_ingredients.normalized_unit_id must be rejected.');
    }

    public function test_mass_assignment_protects_foreign_keys_on_unit_children(): void
    {
        $alias = new UnitAlias;
        $alias->fill([
            'unit_id' => 999,
            'alias' => 'pcs',
            'normalized_alias' => 'pcs',
        ]);
        $this->assertNull($alias->getAttribute('unit_id'));
        $this->assertSame('pcs', $alias->alias);

        $conversion = new IngredientUnitConversion;
        $conversion->fill([
            'ingredient_id' => 999,
            'unit_id' => 888,
            'grams_per_unit' => '18.000000',
        ]);
        $this->assertNull($conversion->getAttribute('ingredient_id'));
        $this->assertNull($conversion->getAttribute('unit_id'));
        $this->assertSame('18.000000', $conversion->grams_per_unit);
    }
}
