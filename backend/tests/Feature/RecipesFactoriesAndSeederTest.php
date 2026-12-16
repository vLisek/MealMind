<?php

namespace Tests\Feature;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeVisibility;
use App\Enums\UnitDimension;
use App\Enums\UserRole;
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
use App\Models\UnitAlias;
use App\Models\User;
use Database\Seeders\RecipesDataTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecipesFactoriesAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_m03_factories_and_states_produce_valid_records_without_creating_admins(): void
    {
        $ingredient = Ingredient::factory()->withoutNutrition()->create();
        $ingredientWithNutrition = Ingredient::factory()->withNutrition()->withDensity()->create();
        $inactiveIngredient = Ingredient::factory()->inactive()->create();
        $source = IngredientSource::factory()->for($ingredient)->create();
        IngredientAlias::factory()->for($ingredient)->create();
        IngredientNutrition::factory()->fromSource($source)->create();

        $massBase = Unit::factory()->base(UnitDimension::Mass)->create();
        UnitAlias::factory()->for($massBase)->create();
        IngredientUnitConversion::factory()->for($ingredient)->for($massBase)->create();

        $property = DietaryProperty::factory()->allergen()->create();
        IngredientDietaryProperty::factory()->for($ingredient)->for($property)->present()->create();

        $category = RecipeCategory::factory()->create();
        $tag = RecipeTag::factory()->create();

        $privateRecipe = Recipe::factory()->private()->create(['category_id' => $category->id]);
        $publicRecipe = Recipe::factory()->public()->create();
        $systemRecipe = Recipe::factory()->system()->imported()->incomplete()->create();
        $copyRecipe = Recipe::factory()->imported($systemRecipe->external_id, $systemRecipe)->create();

        $privateRecipe->tags()->attach($tag->id);
        RecipeIngredient::factory()->for($privateRecipe)->for($ingredient)->normalized($massBase)->create();
        RecipeIngredient::factory()->for($privateRecipe)->descriptive()->create();
        RecipeIngredient::factory()->for($privateRecipe)->unparsed()->create();
        RecipeStep::factory()->for($privateRecipe)->create();
        RecipeImage::factory()->for($privateRecipe)->withAttribution()->create();
        RecipeRating::factory()->for($publicRecipe)->create();
        RecipeComment::factory()->for($publicRecipe)->create();

        $this->assertNotNull($ingredientWithNutrition->nutrition);
        $this->assertFalse($inactiveIngredient->is_active);
        $this->assertSame(RecipeVisibility::Private, $privateRecipe->visibility);
        $this->assertSame(RecipeVisibility::Public, $publicRecipe->visibility);
        $this->assertSame(RecipeOwnerType::System, $systemRecipe->owner_type);
        $this->assertSame($systemRecipe->id, $copyRecipe->source_recipe_id);
        $this->assertSame(0, User::query()->where('role', UserRole::Admin->value)->count());
    }

    public function test_recipes_data_test_seeder_is_idempotent_and_preserves_existing_users(): void
    {
        $existingUser = User::factory()->create([
            'name' => 'Existing Regular User',
            'email' => 'existing-user@example.com',
        ]);
        $existingUser->profile()->create([
            'diet_type' => 'vegan',
            'daily_calorie_target' => 2000,
        ]);

        $this->seed(RecipesDataTestSeeder::class);

        $firstRunCounts = [
            'users' => User::query()->count(),
            'units' => Unit::query()->count(),
            'unit_aliases' => UnitAlias::query()->count(),
            'ingredients' => Ingredient::query()->count(),
            'ingredient_aliases' => IngredientAlias::query()->count(),
            'ingredient_sources' => IngredientSource::query()->count(),
            'ingredient_nutrition' => IngredientNutrition::query()->count(),
            'ingredient_unit_conversions' => IngredientUnitConversion::query()->count(),
            'dietary_properties' => DietaryProperty::query()->count(),
            'ingredient_dietary_properties' => IngredientDietaryProperty::query()->count(),
            'recipe_categories' => RecipeCategory::query()->count(),
            'recipe_tags' => RecipeTag::query()->count(),
            'recipes' => Recipe::query()->count(),
            'recipe_ingredients' => RecipeIngredient::query()->count(),
            'recipe_steps' => RecipeStep::query()->count(),
            'recipe_images' => RecipeImage::query()->count(),
            'recipe_ratings' => RecipeRating::query()->count(),
            'recipe_comments' => RecipeComment::query()->count(),
        ];

        $this->assertSame(3, Unit::query()->where('is_base', true)->count());
        $this->assertTrue(Recipe::query()->where('owner_type', RecipeOwnerType::System->value)->exists());
        $this->assertTrue(Recipe::query()->where('visibility', RecipeVisibility::Public->value)->where('owner_type', RecipeOwnerType::User->value)->exists());
        $this->assertTrue(Recipe::query()->where('visibility', RecipeVisibility::Private->value)->exists());
        $this->assertTrue(Recipe::query()->whereNotNull('source_recipe_id')->exists());
        $this->assertTrue(RecipeIngredient::query()->whereNull('ingredient_id')->whereNotNull('source_ingredient_name')->exists());
        $this->assertTrue(IngredientNutrition::query()->whereNull('carbohydrates_g')->exists());

        // Re-running seeder must not duplicate records or alter existing users
        $this->seed(RecipesDataTestSeeder::class);

        foreach ($firstRunCounts as $table => $expectedCount) {
            $this->assertDatabaseCount($table, $expectedCount);
        }

        $this->assertDatabaseHas('users', [
            'id' => $existingUser->id,
            'name' => 'Existing Regular User',
            'role' => UserRole::User->value,
        ]);
        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $existingUser->id,
            'diet_type' => 'vegan',
            'daily_calorie_target' => 2000,
        ]);
        $this->assertSame(0, User::query()->where('role', UserRole::Admin->value)->count());
    }
}
