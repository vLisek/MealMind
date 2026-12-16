<?php

namespace Tests\Feature;

use App\Enums\UnitDimension;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeImage;
use App\Models\RecipeIngredient;
use App\Models\RecipeStep;
use App\Models\RecipeTag;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class RecipeStructureAndAssetsTest extends TestCase
{
    use AssertsDatabaseRejections, RefreshDatabase;

    public function test_recipe_ingredients_support_catalog_off_catalog_unparsed_and_repeated_products(): void
    {
        $recipe = Recipe::factory()->create();
        $flour = Ingredient::factory()->create(['name' => 'Mąka pszenna']);
        $gram = Unit::factory()->base(UnitDimension::Mass)->create();
        $ingredientsCountBefore = Ingredient::query()->count();

        // Same catalog product twice (dough + topping) inserted out of position order
        $recipe->ingredients()->create([
            'ingredient_id' => $flour->id,
            'unit_id' => $gram->id,
            'quantity' => '100.000000',
            'normalized_quantity' => '100.000000',
            'normalized_unit_id' => $gram->id,
            'notes' => 'Na posypkę',
            'position' => 4,
        ]);
        $recipe->ingredients()->create([
            'ingredient_id' => $flour->id,
            'unit_id' => $gram->id,
            'quantity' => '250.500000',
            'normalized_quantity' => null,
            'normalized_unit_id' => null,
            'notes' => 'Do ciasta',
            'position' => 1,
        ]);

        // Off-catalog descriptive ingredient
        $recipe->ingredients()->create([
            'ingredient_id' => null,
            'unit_id' => null,
            'quantity' => null,
            'source_ingredient_name' => 'Domowa mieszanka przypraw',
            'source_quantity_text' => 'Do smaku',
            'position' => 2,
        ]);

        // Unparsed imported ingredient with unknown unit & quantity
        $recipe->ingredients()->create([
            'ingredient_id' => null,
            'unit_id' => null,
            'quantity' => null,
            'source_ingredient_name' => 'Mixed herbs',
            'source_quantity_text' => 'To taste',
            'position' => 3,
        ]);

        // Off-catalog ingredient must NOT auto-create a catalog ingredient row
        $this->assertSame($ingredientsCountBefore, Ingredient::query()->count());

        $ordered = $recipe->fresh()->ingredients;
        $this->assertSame([1, 2, 3, 4], $ordered->pluck('position')->all());
        $this->assertSame('250.500000', $ordered[0]->quantity);
        $this->assertSame($flour->id, $ordered[0]->ingredient?->id);
        $this->assertSame($gram->id, $ordered[0]->unit?->id);
        $this->assertNull($ordered[1]->ingredient_id);
        $this->assertSame('Domowa mieszanka przypraw', $ordered[1]->source_ingredient_name);
        $this->assertSame($gram->id, $ordered[3]->normalizedUnit?->id);
    }

    public function test_recipe_ingredient_and_step_constraints(): void
    {
        $recipe = Recipe::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $gram = Unit::factory()->base(UnitDimension::Mass)->create();

        $this->assertDatabaseRejects(function () use ($recipe): void {
            DB::table('recipe_ingredients')->insert([
                'recipe_id' => $recipe->id,
                'ingredient_id' => null,
                'source_ingredient_name' => null,
                'position' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Ingredient row without catalog ingredient or descriptive name must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipe): void {
            DB::table('recipe_ingredients')->insert([
                'recipe_id' => $recipe->id,
                'ingredient_id' => null,
                'source_ingredient_name' => '   ',
                'position' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Blank source_ingredient_name must be rejected.');

        $badQuantities = [
            '0' => self::SQLSTATE_CHECK_VIOLATION,
            '-10' => self::SQLSTATE_CHECK_VIOLATION,
            'NaN' => self::SQLSTATE_CHECK_VIOLATION,
            'Infinity' => self::SQLSTATE_NUMERIC_VALUE_OUT_OF_RANGE,
        ];

        foreach ($badQuantities as $badQuantity => $expectedSqlState) {
            $this->assertDatabaseRejects(function () use ($recipe, $ingredient, $badQuantity): void {
                DB::table('recipe_ingredients')->insert([
                    'recipe_id' => $recipe->id,
                    'ingredient_id' => $ingredient->id,
                    'quantity' => $badQuantity,
                    'position' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, $expectedSqlState, "Invalid quantity [{$badQuantity}] must be rejected.");
        }

        $this->assertDatabaseRejects(function () use ($recipe, $ingredient): void {
            DB::table('recipe_ingredients')->insert([
                'recipe_id' => $recipe->id,
                'ingredient_id' => $ingredient->id,
                'normalized_quantity' => '100.000000',
                'normalized_unit_id' => null,
                'position' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'normalized_quantity without normalized_unit_id must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipe, $ingredient, $gram): void {
            DB::table('recipe_ingredients')->insert([
                'recipe_id' => $recipe->id,
                'ingredient_id' => $ingredient->id,
                'normalized_quantity' => null,
                'normalized_unit_id' => $gram->id,
                'position' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'normalized_unit_id without normalized_quantity must be rejected.');

        RecipeIngredient::factory()->for($recipe)->for($ingredient)->create(['position' => 1]);

        $this->assertDatabaseRejects(function () use ($recipe, $ingredient): void {
            DB::table('recipe_ingredients')->insert([
                'recipe_id' => $recipe->id,
                'ingredient_id' => $ingredient->id,
                'position' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate ingredient position in same recipe must be rejected.');

        // Steps ordering & constraints
        $recipe->steps()->create(['position' => 2, 'instruction' => 'Krok drugi']);
        $recipe->steps()->create(['position' => 1, 'instruction' => 'Krok pierwszy']);

        $this->assertSame([1, 2], $recipe->fresh()->steps->pluck('position')->all());

        $this->assertDatabaseRejects(function () use ($recipe): void {
            DB::table('recipe_steps')->insert([
                'recipe_id' => $recipe->id,
                'position' => 1,
                'instruction' => 'Duplikat pozycji',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate step position must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipe): void {
            DB::table('recipe_steps')->insert([
                'recipe_id' => $recipe->id,
                'position' => 0,
                'instruction' => 'Niepoprawna pozycja',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Non-positive step position must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipe): void {
            DB::table('recipe_steps')->insert([
                'recipe_id' => $recipe->id,
                'position' => 3,
                'instruction' => '   ',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Blank step instruction must be rejected.');
    }

    public function test_copy_ingredients_and_steps_are_independent_of_source_recipe(): void
    {
        $source = Recipe::factory()->system()->imported('52999')->create();
        $copy = Recipe::factory()->for(User::factory())->imported('52999', $source)->create();

        $source->ingredients()->create(['source_ingredient_name' => 'Oryginał', 'position' => 1]);
        $source->steps()->create(['position' => 1, 'instruction' => 'Oryginalny krok']);

        $copyIngredient = $copy->ingredients()->create(['source_ingredient_name' => 'Wersja kopii', 'position' => 1]);
        $copyStep = $copy->steps()->create(['position' => 1, 'instruction' => 'Krok kopii']);

        $copyIngredient->update(['source_ingredient_name' => 'Zmieniona kopia']);
        $copyStep->update(['instruction' => 'Zmieniony krok kopii']);

        $this->assertSame('Oryginał', $source->fresh()->ingredients->first()->source_ingredient_name);
        $this->assertSame('Oryginalny krok', $source->fresh()->steps->first()->instruction);
    }

    public function test_categories_tags_and_images_relations_and_constraints(): void
    {
        $category = RecipeCategory::factory()->create(['slug' => 'obiady']);
        $tagQuick = RecipeTag::factory()->create(['slug' => 'szybkie']);
        $tagHome = RecipeTag::factory()->create(['slug' => 'domowe']);

        $recipeWithCategory = Recipe::factory()->create(['category_id' => $category->id]);
        $recipeWithoutCategory = Recipe::factory()->create(['category_id' => null]);

        $this->assertSame($category->id, $recipeWithCategory->category?->id);
        $this->assertNull($recipeWithoutCategory->category);
        $this->assertCount(1, $category->recipes);

        $recipeWithCategory->tags()->attach([$tagQuick->id, $tagHome->id]);
        $this->assertCount(2, $recipeWithCategory->fresh()->tags);
        $this->assertCount(1, $tagQuick->recipes);

        $this->assertDatabaseRejects(function () use ($recipeWithCategory, $tagQuick): void {
            DB::table('recipe_tag')->insert([
                'recipe_id' => $recipeWithCategory->id,
                'recipe_tag_id' => $tagQuick->id,
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate recipe-tag assignment must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('recipe_categories')->insert([
                'name' => 'Duplikat',
                'slug' => 'obiady',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate category slug must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('recipe_tags')->insert([
                'name' => 'Duplikat',
                'slug' => 'szybkie',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate tag slug must be rejected.');

        // Images (1:1 and unique disk/path)
        $image = RecipeImage::factory()->for($recipeWithCategory)->create([
            'disk' => 'local',
            'path' => 'recipes/unique-photo.jpg',
        ]);
        $this->assertSame($image->id, $recipeWithCategory->fresh()->image?->id);
        $this->assertNull($recipeWithoutCategory->fresh()->image);

        $this->assertDatabaseRejects(function () use ($recipeWithCategory): void {
            DB::table('recipe_images')->insert([
                'recipe_id' => $recipeWithCategory->id,
                'disk' => 'local',
                'path' => 'recipes/second-photo.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1024,
                'width' => 800,
                'height' => 600,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Second image for the same recipe must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipeWithoutCategory): void {
            DB::table('recipe_images')->insert([
                'recipe_id' => $recipeWithoutCategory->id,
                'disk' => 'local',
                'path' => 'recipes/unique-photo.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1024,
                'width' => 800,
                'height' => 600,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Sharing the same (disk, path) across recipes must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipeWithoutCategory): void {
            DB::table('recipe_images')->insert([
                'recipe_id' => $recipeWithoutCategory->id,
                'disk' => 'local',
                'path' => 'recipes/bad-size.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 0,
                'width' => 800,
                'height' => 600,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Zero image size_bytes must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipeWithoutCategory): void {
            DB::table('recipe_images')->insert([
                'recipe_id' => $recipeWithoutCategory->id,
                'disk' => 'local',
                'path' => 'recipes/bad-dimensions.jpg',
                'mime_type' => 'image/jpeg',
                'size_bytes' => 1024,
                'width' => 0,
                'height' => -10,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Non-positive image dimensions must be rejected.');
    }

    public function test_mass_assignment_protects_recipe_id_on_child_models(): void
    {
        $ingredient = new RecipeIngredient;
        $ingredient->fill(['recipe_id' => 999, 'position' => 1, 'source_ingredient_name' => 'Sól']);
        $this->assertNull($ingredient->getAttribute('recipe_id'));

        $step = new RecipeStep;
        $step->fill(['recipe_id' => 999, 'position' => 1, 'instruction' => 'Wymieszaj.']);
        $this->assertNull($step->getAttribute('recipe_id'));

        $image = new RecipeImage;
        $image->fill(['recipe_id' => 999, 'disk' => 'local', 'path' => 'recipes/a.jpg']);
        $this->assertNull($image->getAttribute('recipe_id'));
    }

    public function test_whitespace_only_recipe_texts_are_rejected_while_multiline_text_and_null_are_accepted(): void
    {
        $owner = User::factory()->create();
        $recipe = Recipe::factory()->for($owner)->create();
        $ingredient = Ingredient::factory()->create();

        foreach (['', '   ', "\t", "\n", " \t\r\n "] as $blank) {
            $this->assertDatabaseRejects(function () use ($owner, $blank): void {
                DB::table('recipes')->insert([
                    'user_id' => $owner->id,
                    'owner_type' => 'user',
                    'title' => $blank,
                    'visibility' => 'private',
                    'source' => 'manual',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, self::SQLSTATE_CHECK_VIOLATION, 'Whitespace-only recipe title must be rejected.');

            $this->assertDatabaseRejects(function () use ($recipe, $blank): void {
                DB::table('recipe_ingredients')->insert([
                    'recipe_id' => $recipe->id,
                    'ingredient_id' => null,
                    'source_ingredient_name' => $blank,
                    'position' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, self::SQLSTATE_CHECK_VIOLATION, 'Whitespace-only descriptive ingredient name must be rejected.');

            $this->assertDatabaseRejects(function () use ($recipe, $blank): void {
                DB::table('recipe_steps')->insert([
                    'recipe_id' => $recipe->id,
                    'position' => 1,
                    'instruction' => $blank,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, self::SQLSTATE_CHECK_VIOLATION, 'Whitespace-only step instruction must be rejected.');
        }

        // Valid multiline text and allowed NULL values must be accepted
        $catalogItem = $recipe->ingredients()->create([
            'ingredient_id' => $ingredient->id,
            'source_ingredient_name' => null,
            'position' => 1,
        ]);
        $multilineStep = $recipe->steps()->create([
            'position' => 1,
            'instruction' => "Rozgrzej patelnię.\n\tSmaż przez 3 minuty.",
        ]);

        $this->assertNull($catalogItem->fresh()->source_ingredient_name);
        $this->assertSame("Rozgrzej patelnię.\n\tSmaż przez 3 minuty.", $multilineStep->fresh()->instruction);
    }
}
