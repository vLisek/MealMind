<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class IngredientCatalogAndNutritionTest extends TestCase
{
    use AssertsDatabaseRejections, RefreshDatabase;

    public function test_ingredient_can_exist_without_nutrition_and_with_precise_density(): void
    {
        $ingredient = Ingredient::factory()
            ->withDensity('0.920000')
            ->create();

        $fresh = $ingredient->fresh();
        $this->assertNotNull($fresh);
        $this->assertNull($fresh->nutrition);
        $this->assertSame('0.920000', $fresh->density_g_per_ml);
        $this->assertTrue($fresh->is_active);
    }

    public function test_nutrition_distinguishes_zero_values_from_null_and_preserves_decimal_precision(): void
    {
        $zeroIngredient = Ingredient::factory()->create();
        $zeroNutrition = IngredientNutrition::factory()
            ->for($zeroIngredient)
            ->zeroValues()
            ->create();

        $freshZero = $zeroNutrition->fresh();
        $this->assertSame('0.0000', $freshZero->energy_kcal);
        $this->assertSame('0.0000', $freshZero->protein_g);
        $this->assertSame('0.0000', $freshZero->carbohydrates_g);
        $this->assertSame('0.0000', $freshZero->fat_g);

        $incompleteIngredient = Ingredient::factory()->create();
        $incompleteNutrition = IngredientNutrition::factory()
            ->for($incompleteIngredient)
            ->incomplete()
            ->create([
                'energy_kcal' => '130.1234',
            ]);

        $freshIncomplete = $incompleteNutrition->fresh();
        $this->assertSame('130.1234', $freshIncomplete->energy_kcal);
        $this->assertNull($freshIncomplete->protein_g);
        $this->assertNull($freshIncomplete->carbohydrates_g);
        $this->assertNull($freshIncomplete->fat_g);
    }

    public function test_negative_and_special_numeric_values_are_rejected_by_postgresql(): void
    {
        $ingredient = Ingredient::factory()->create();

        $this->assertDatabaseRejects(function (): void {
            DB::table('ingredients')->insert([
                'name' => 'Bad Density',
                'normalized_name' => 'bad density',
                'density_g_per_ml' => 0,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Zero density must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('ingredients')->insert([
                'name' => 'NaN Density',
                'normalized_name' => 'nan density',
                'density_g_per_ml' => 'NaN',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'NaN density must be rejected.');

        $this->assertDatabaseRejects(function () use ($ingredient): void {
            DB::table('ingredient_nutrition')->insert([
                'ingredient_id' => $ingredient->id,
                'energy_kcal' => -1,
                'source' => 'manual',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Negative energy_kcal must be rejected.');

        $specialCases = [
            'NaN' => self::SQLSTATE_CHECK_VIOLATION,
            'Infinity' => self::SQLSTATE_NUMERIC_VALUE_OUT_OF_RANGE,
            '-Infinity' => self::SQLSTATE_NUMERIC_VALUE_OUT_OF_RANGE,
        ];

        foreach ($specialCases as $specialValue => $expectedSqlState) {
            $this->assertDatabaseRejects(function () use ($ingredient, $specialValue): void {
                DB::table('ingredient_nutrition')->insert([
                    'ingredient_id' => $ingredient->id,
                    'protein_g' => $specialValue,
                    'source' => 'manual',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, $expectedSqlState, "Special NUMERIC value [{$specialValue}] must be rejected.");
        }
    }

    public function test_second_nutrition_record_for_same_ingredient_is_rejected(): void
    {
        $ingredient = Ingredient::factory()->create();
        IngredientNutrition::factory()->for($ingredient)->create();

        $this->assertDatabaseRejects(function () use ($ingredient): void {
            DB::table('ingredient_nutrition')->insert([
                'ingredient_id' => $ingredient->id,
                'energy_kcal' => '100.0000',
                'source' => 'manual',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate ingredient_nutrition PK must be rejected.');
    }

    public function test_nutrition_source_must_belong_to_the_same_ingredient_and_be_present_for_external_sources(): void
    {
        $ingredientA = Ingredient::factory()->create();
        $ingredientB = Ingredient::factory()->create();
        $sourceOfA = IngredientSource::factory()->for($ingredientA)->create([
            'source' => 'usda_fdc',
        ]);
        $otherSourceOfB = IngredientSource::factory()->for($ingredientB)->create([
            'source' => 'synthetic_test_source',
        ]);

        // Valid external source (same ingredient + same source type)
        $valid = IngredientNutrition::factory()->fromSource($sourceOfA)->create();
        $this->assertSame($sourceOfA->id, $valid->ingredientSource?->id);
        $this->assertSame($valid->ingredient_id, $sourceOfA->nutrition?->ingredient_id);

        // Source belonging to another ingredient is rejected
        $this->assertDatabaseRejects(function () use ($ingredientB, $sourceOfA): void {
            DB::table('ingredient_nutrition')->insert([
                'ingredient_id' => $ingredientB->id,
                'energy_kcal' => '50.0000',
                'source' => $sourceOfA->source,
                'ingredient_source_id' => $sourceOfA->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_FOREIGN_KEY_VIOLATION, 'Linking nutrition to another ingredient source must be rejected.');

        // Source of a different kind belonging to the same ingredient is rejected
        $this->assertDatabaseRejects(function () use ($ingredientB, $otherSourceOfB): void {
            DB::table('ingredient_nutrition')->insert([
                'ingredient_id' => $ingredientB->id,
                'energy_kcal' => '50.0000',
                'source' => 'usda_fdc',
                'ingredient_source_id' => $otherSourceOfB->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_FOREIGN_KEY_VIOLATION, 'Linking nutrition to a source with a mismatched source type must be rejected.');

        // External source without ingredient_source_id is rejected
        $this->assertDatabaseRejects(function () use ($ingredientB): void {
            DB::table('ingredient_nutrition')->insert([
                'ingredient_id' => $ingredientB->id,
                'energy_kcal' => '50.0000',
                'source' => 'usda_fdc',
                'ingredient_source_id' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'External nutrition source without ingredient_source_id must be rejected.');

        // Manual nutrition referencing an external source is rejected
        $this->assertDatabaseRejects(function () use ($ingredientB, $otherSourceOfB): void {
            DB::table('ingredient_nutrition')->insert([
                'ingredient_id' => $ingredientB->id,
                'energy_kcal' => '50.0000',
                'source' => 'manual',
                'ingredient_source_id' => $otherSourceOfB->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Manual nutrition with ingredient_source_id must be rejected.');

        // Referenced source cannot be deleted directly, but deleting the unused ingredient cascades cleanly
        $this->assertDatabaseRejects(function () use ($sourceOfA): void {
            DB::table('ingredient_sources')->where('id', $sourceOfA->id)->delete();
        }, self::SQLSTATE_FOREIGN_KEY_VIOLATION, 'Deleting a referenced ingredient_source directly must be rejected.');

        $ingredientAId = $ingredientA->id;
        $ingredientA->delete();

        $this->assertDatabaseMissing('ingredients', ['id' => $ingredientAId]);
        $this->assertDatabaseMissing('ingredient_sources', ['id' => $sourceOfA->id]);
        $this->assertDatabaseMissing('ingredient_nutrition', ['ingredient_id' => $ingredientAId]);
    }

    public function test_ingredient_source_uniqueness_and_alias_rules(): void
    {
        $ingredientA = Ingredient::factory()->create();
        $ingredientB = Ingredient::factory()->create();

        IngredientSource::factory()->for($ingredientA)->create([
            'source' => 'usda_fdc',
            'external_id' => '123456',
        ]);

        $this->assertDatabaseRejects(function () use ($ingredientB): void {
            DB::table('ingredient_sources')->insert([
                'ingredient_id' => $ingredientB->id,
                'source' => 'usda_fdc',
                'external_id' => '123456',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate (source, external_id) across ingredients must be rejected.');

        $aliasA = IngredientAlias::factory()->for($ingredientA)->create([
            'name' => 'Oberżyna',
            'normalized_name' => 'oberzyna',
            'locale' => 'pl',
        ]);

        $aliasB = IngredientAlias::factory()->for($ingredientB)->create([
            'name' => 'Oberżyna',
            'normalized_name' => 'oberzyna',
            'locale' => 'pl',
        ]);

        $this->assertSame($ingredientA->id, $aliasA->ingredient->id);
        $this->assertSame($ingredientB->id, $aliasB->ingredient->id);

        $this->assertDatabaseRejects(function () use ($ingredientA): void {
            DB::table('ingredient_aliases')->insert([
                'ingredient_id' => $ingredientA->id,
                'name' => 'Oberzyna duplikat',
                'normalized_name' => 'oberzyna',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate alias for the same ingredient must be rejected.');
    }

    public function test_used_ingredient_cannot_be_deleted_but_can_be_deactivated(): void
    {
        $ingredient = Ingredient::factory()->withNutrition()->create();
        $recipe = Recipe::factory()->create();
        RecipeIngredient::factory()->for($recipe)->for($ingredient)->create(['position' => 1]);

        $this->assertDatabaseRejects(function () use ($ingredient): void {
            DB::table('ingredients')->where('id', $ingredient->id)->delete();
        }, self::SQLSTATE_RESTRICT_VIOLATION, 'Deleting an ingredient referenced by a recipe must be rejected.');

        $ingredient->update(['is_active' => false]);

        $this->assertFalse($ingredient->fresh()->is_active);
        $this->assertNotNull($ingredient->fresh()->nutrition);
        $this->assertSame(1, $recipe->ingredients()->count());
    }

    public function test_mass_assignment_protects_provenance_and_foreign_keys_on_catalog_children(): void
    {
        $alias = new IngredientAlias;
        $alias->fill([
            'ingredient_id' => 999,
            'name' => 'Eggplant',
            'normalized_name' => 'eggplant',
        ]);
        $this->assertNull($alias->getAttribute('ingredient_id'));
        $this->assertSame('Eggplant', $alias->name);

        $source = new IngredientSource;
        $source->fill([
            'ingredient_id' => 999,
            'source' => 'usda_fdc',
            'external_id' => '99999',
            'source_name' => 'Eggplant, raw',
        ]);
        $this->assertNull($source->getAttribute('ingredient_id'));
        $this->assertNull($source->getAttribute('source'));
        $this->assertNull($source->getAttribute('external_id'));
        $this->assertSame('Eggplant, raw', $source->source_name);

        $nutrition = new IngredientNutrition;
        $nutrition->fill([
            'ingredient_id' => 999,
            'source' => 'usda_fdc',
            'ingredient_source_id' => 888,
            'energy_kcal' => '25.0000',
        ]);
        $this->assertNull($nutrition->getAttribute('ingredient_id'));
        $this->assertNull($nutrition->getAttribute('source'));
        $this->assertNull($nutrition->getAttribute('ingredient_source_id'));
        $this->assertSame('25.0000', $nutrition->energy_kcal);
    }

    public function test_whitespace_only_ingredient_names_are_rejected_while_text_with_whitespace_is_accepted(): void
    {
        foreach (['', '   ', "\t", "\n", " \t\r\n "] as $blank) {
            $this->assertDatabaseRejects(function () use ($blank): void {
                DB::table('ingredients')->insert([
                    'name' => $blank,
                    'normalized_name' => 'valid',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, self::SQLSTATE_CHECK_VIOLATION, 'Whitespace-only ingredient name must be rejected.');
        }

        $ingredient = Ingredient::factory()->create([
            'name' => "Pomidor\tmalinowy",
            'normalized_name' => 'pomidor malinowy',
            'description' => null,
        ]);

        $this->assertSame("Pomidor\tmalinowy", $ingredient->fresh()->name);
        $this->assertNull($ingredient->fresh()->description);
    }
}
