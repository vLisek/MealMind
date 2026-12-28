<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus;
use App\Enums\DietaryPropertyType;
use App\Enums\DietType;
use App\Enums\UnitDimension;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Models\IngredientDietaryProperty;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Models\IngredientUnitConversion;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeComment;
use App\Models\RecipeImage;
use App\Models\RecipeIngredient;
use App\Models\RecipeRating;
use App\Models\RecipeStep;
use App\Models\RecipeTag;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class DietaryPropertiesReviewsAndDeletionTest extends TestCase
{
    use AssertsDatabaseRejections, RefreshDatabase;

    public function test_dietary_properties_three_state_semantics_and_profile_compatibility(): void
    {
        $vegan = DietaryProperty::factory()->diet()->create([
            'code' => DietType::Vegan->value,
            'name' => 'Wegańska',
        ]);
        $glutenAllergen = DietaryProperty::factory()->allergen()->create([
            'code' => 'gluten',
            'name' => 'Gluten (alergen)',
        ]);
        $glutenIntolerance = DietaryProperty::factory()->intolerance()->create([
            'code' => 'gluten',
            'name' => 'Gluten (nietolerancja)',
        ]);
        $porkRestriction = DietaryProperty::factory()->restriction()->create([
            'code' => 'pork',
            'name' => 'Wieprzowina',
        ]);

        $ingredient = Ingredient::factory()->create();

        $present = IngredientDietaryProperty::factory()
            ->for($ingredient)
            ->for($vegan)
            ->present()
            ->create(['source' => 'manual_review']);

        $absent = IngredientDietaryProperty::factory()
            ->for($ingredient)
            ->for($glutenAllergen)
            ->absent()
            ->create(['source' => 'manual_review']);

        $unknown = IngredientDietaryProperty::factory()
            ->for($ingredient)
            ->for($glutenIntolerance)
            ->unknown()
            ->create(['source' => 'unverified']);

        $this->assertSame(DietaryPropertyStatus::Present, $present->fresh()->status);
        $this->assertSame(DietaryPropertyStatus::Absent, $absent->fresh()->status);
        $this->assertSame(DietaryPropertyStatus::Unknown, $unknown->fresh()->status);
        $this->assertSame('manual_review', $present->fresh()->source);
        $this->assertCount(3, $ingredient->dietaryProperties);
        $this->assertCount(1, $vegan->ingredientDietaryProperties);

        // Missing record for porkRestriction does NOT imply confirmed absence
        $this->assertFalse(
            $ingredient->dietaryProperties()
                ->where('dietary_property_id', $porkRestriction->id)
                ->exists()
        );

        $this->assertDatabaseRejects(function (): void {
            DB::table('dietary_properties')->insert([
                'type' => 'diet',
                'code' => 'vegan',
                'name' => 'Duplicate Vegan',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate (type, code) dietary property must be rejected.');

        $this->assertDatabaseRejects(function (): void {
            DB::table('dietary_properties')->insert([
                'type' => 'invalid_group',
                'code' => 'custom',
                'name' => 'Invalid Group',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Invalid dietary_properties.type must be rejected.');

        $this->assertDatabaseRejects(function () use ($ingredient, $porkRestriction): void {
            DB::table('ingredient_dietary_properties')->insert([
                'ingredient_id' => $ingredient->id,
                'dietary_property_id' => $porkRestriction->id,
                'status' => 'maybe',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Invalid dietary status must be rejected.');

        $this->assertDatabaseRejects(function () use ($ingredient, $vegan): void {
            DB::table('ingredient_dietary_properties')->insert([
                'ingredient_id' => $ingredient->id,
                'dietary_property_id' => $vegan->id,
                'status' => DietaryPropertyStatus::Absent->value,
                'source' => 'manual_review',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Duplicate (ingredient_id, dietary_property_id) must be rejected.');

        $this->assertDatabaseRejects(function () use ($vegan): void {
            DB::table('dietary_properties')->where('id', $vegan->id)->delete();
        }, self::SQLSTATE_RESTRICT_VIOLATION, 'Deleting referenced dietary_property must be rejected.');
    }

    public function test_ratings_and_comments_constraints_independence_and_mass_assignment(): void
    {
        $recipe = Recipe::factory()->public()->create();
        $reviewerA = User::factory()->create();
        $reviewerB = User::factory()->create();

        // Rating without comment and comment without rating
        $ratingA = RecipeRating::factory()->for($recipe)->for($reviewerA)->create(['rating' => 5]);
        $ratingB = RecipeRating::factory()->for($recipe)->for($reviewerB)->create(['rating' => 1]);

        $commentOnlyUser = User::factory()->create();
        $comment1 = RecipeComment::factory()->for($recipe)->for($commentOnlyUser)->create(['content' => 'Pierwszy komentarz']);
        $comment2 = RecipeComment::factory()->for($recipe)->for($commentOnlyUser)->create(['content' => 'Drugi komentarz']);

        $this->assertSame(2, $recipe->ratings()->count());
        $this->assertSame(2, $recipe->comments()->count());
        $this->assertSame(1, $reviewerA->recipeRatings()->count());
        $this->assertSame(2, $commentOnlyUser->recipeComments()->count());
        $this->assertSame($recipe->id, $ratingA->recipe->id);
        $this->assertSame($reviewerB->id, $ratingB->user->id);
        $this->assertSame($commentOnlyUser->id, $comment1->user->id);
        $this->assertSame($recipe->id, $comment2->recipe->id);

        foreach ([0, 6] as $invalidRating) {
            $this->assertDatabaseRejects(function () use ($recipe, $commentOnlyUser, $invalidRating): void {
                DB::table('recipe_ratings')->insert([
                    'recipe_id' => $recipe->id,
                    'user_id' => $commentOnlyUser->id,
                    'rating' => $invalidRating,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, self::SQLSTATE_CHECK_VIOLATION, "Rating [{$invalidRating}] outside 1..5 must be rejected.");
        }

        $this->assertDatabaseRejects(function () use ($recipe, $reviewerA): void {
            DB::table('recipe_ratings')->insert([
                'recipe_id' => $recipe->id,
                'user_id' => $reviewerA->id,
                'rating' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_UNIQUE_VIOLATION, 'Second rating by the same user for the same recipe must be rejected.');

        $this->assertDatabaseRejects(function () use ($recipe, $reviewerA): void {
            DB::table('recipe_comments')->insert([
                'recipe_id' => $recipe->id,
                'user_id' => $reviewerA->id,
                'content' => '   ',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, self::SQLSTATE_CHECK_VIOLATION, 'Blank comment content must be rejected.');

        $ratingModel = new RecipeRating;
        $ratingModel->fill(['recipe_id' => 999, 'user_id' => 888, 'rating' => 4]);
        $this->assertNull($ratingModel->getAttribute('recipe_id'));
        $this->assertNull($ratingModel->getAttribute('user_id'));
        $this->assertSame(4, $ratingModel->rating);

        $commentModel = new RecipeComment;
        $commentModel->fill(['recipe_id' => 999, 'user_id' => 888, 'content' => 'Smaczne']);
        $this->assertNull($commentModel->getAttribute('recipe_id'));
        $this->assertNull($commentModel->getAttribute('user_id'));
        $this->assertSame('Smaczne', $commentModel->content);

        foreach (['', '   ', "\t", "\n", " \t\r\n "] as $blankComment) {
            $this->assertDatabaseRejects(function () use ($recipe, $reviewerA, $blankComment): void {
                DB::table('recipe_comments')->insert([
                    'recipe_id' => $recipe->id,
                    'user_id' => $reviewerA->id,
                    'content' => $blankComment,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, self::SQLSTATE_CHECK_VIOLATION, 'Whitespace-only comment content must be rejected.');
        }

        $multilineComment = RecipeComment::factory()->for($recipe)->for($reviewerA)->create([
            'content' => "Świetny przepis!\n\tZrobię ponownie.",
        ]);
        $this->assertSame("Świetny przepis!\n\tZrobię ponownie.", $multilineComment->fresh()->content);
    }

    public function test_deletion_cascades_and_restrictions_leave_no_orphaned_records(): void
    {
        $owner = User::factory()->create();
        $reviewer = User::factory()->create();
        $category = RecipeCategory::factory()->create();
        $tag = RecipeTag::factory()->create();
        $ingredient = Ingredient::factory()->create();
        $gram = Unit::factory()->base(UnitDimension::Mass)->create();

        $recipe = Recipe::factory()->for($owner)->public()->create([
            'category_id' => $category->id,
        ]);
        $recipe->tags()->attach($tag->id);
        RecipeIngredient::factory()->for($recipe)->for($ingredient)->create([
            'unit_id' => $gram->id,
            'position' => 1,
        ]);
        RecipeStep::factory()->for($recipe)->create(['position' => 1]);
        RecipeImage::factory()->for($recipe)->create();
        RecipeRating::factory()->for($recipe)->for($reviewer)->create(['rating' => 5]);
        RecipeComment::factory()->for($recipe)->for($reviewer)->create();

        // Used category cannot be deleted while referenced by a recipe
        $this->assertDatabaseRejects(function () use ($category): void {
            DB::table('recipe_categories')->where('id', $category->id)->delete();
        }, self::SQLSTATE_RESTRICT_VIOLATION, 'Deleting category referenced by a recipe must be rejected.');

        // Deleting recipe cascades dependent records while preserving catalog entities
        $recipeId = $recipe->id;
        $recipe->delete();

        $this->assertDatabaseMissing('recipe_ingredients', ['recipe_id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_steps', ['recipe_id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_images', ['recipe_id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_ratings', ['recipe_id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_comments', ['recipe_id' => $recipeId]);
        $this->assertDatabaseMissing('recipe_tag', ['recipe_id' => $recipeId]);
        $this->assertDatabaseHas('ingredients', ['id' => $ingredient->id]);
        $this->assertDatabaseHas('units', ['id' => $gram->id]);
        $this->assertDatabaseHas('recipe_categories', ['id' => $category->id]);
        $this->assertDatabaseHas('recipe_tags', ['id' => $tag->id]);

        // Deleting a user cascades their recipes, ratings, comments, while keeping system recipes
        $systemRecipe = Recipe::factory()->system()->imported('52888')->create();
        $userRecipe = Recipe::factory()->for($owner)->create();
        RecipeRating::factory()->for($systemRecipe)->for($owner)->create(['rating' => 4]);
        RecipeComment::factory()->for($systemRecipe)->for($owner)->create();

        $owner->delete();

        $this->assertDatabaseMissing('recipes', ['id' => $userRecipe->id]);
        $this->assertDatabaseMissing('recipe_ratings', ['user_id' => $owner->id]);
        $this->assertDatabaseMissing('recipe_comments', ['user_id' => $owner->id]);
        $this->assertDatabaseHas('recipes', ['id' => $systemRecipe->id]);

        // Unused catalog ingredient cascades all child tables cleanly (including source + nutrition referencing it)
        $standaloneIngredient = Ingredient::factory()->create();
        $source = IngredientSource::factory()->for($standaloneIngredient)->create();
        IngredientAlias::factory()->for($standaloneIngredient)->create();
        IngredientNutrition::factory()->fromSource($source)->create();
        IngredientUnitConversion::factory()->for($standaloneIngredient)->create();
        $property = DietaryProperty::factory()->create(['type' => DietaryPropertyType::Allergen]);
        IngredientDietaryProperty::factory()->for($standaloneIngredient)->for($property)->create();

        // Direct deletion of an IngredientSource referenced by IngredientNutrition is rejected
        $this->assertDatabaseRejects(function () use ($source): void {
            DB::table('ingredient_sources')->where('id', $source->id)->delete();
        }, self::SQLSTATE_FOREIGN_KEY_VIOLATION, 'Direct deletion of referenced ingredient_source must be rejected.');

        // Deleting the entire unused Ingredient cascades cleanly without violating composite FK
        $standaloneId = $standaloneIngredient->id;
        $standaloneIngredient->delete();

        $this->assertDatabaseMissing('ingredients', ['id' => $standaloneId]);
        $this->assertDatabaseMissing('ingredient_aliases', ['ingredient_id' => $standaloneId]);
        $this->assertDatabaseMissing('ingredient_sources', ['ingredient_id' => $standaloneId]);
        $this->assertDatabaseMissing('ingredient_nutrition', ['ingredient_id' => $standaloneId]);
        $this->assertDatabaseMissing('ingredient_unit_conversions', ['ingredient_id' => $standaloneId]);
        $this->assertDatabaseMissing('ingredient_dietary_properties', ['ingredient_id' => $standaloneId]);
    }
}
