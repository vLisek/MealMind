<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus;
use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Enums\UnitDimension;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeImage;
use App\Models\User;
use App\Services\Dietary\RecipeDietaryQuery;
use App\Services\Ingredients\Usda\UsdaCatalogWriter;
use App\Services\Recipes\RecipeImageService;
use App\Services\Recipes\RecipeNutritionCalculator;
use Database\Seeders\Data\DemoIngredientsData;
use Database\Seeders\Data\DemoRecipesData;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoRecipeSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\InteractsWithRecipeApi;
use Tests\TestCase;

class DemoRecipeSeederTest extends TestCase
{
    use DatabaseTruncation, InteractsWithRecipeApi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mealmind_test', DB::selectOne('SELECT current_database() AS name')->name);
        $this->assertSame(0, DB::transactionLevel());

        Storage::fake('recipe_images');
        config()->set('recipes.demo.seed_password', self::TEST_PASSWORD);
    }

    protected function tearDown(): void
    {
        $this->truncateDatabaseTables();

        parent::tearDown();
    }

    public function test_demo_seeder_populates_complete_dataset_with_valid_provenance_categories_units_and_images(): void
    {
        $this->seed(DemoRecipeSeeder::class);

        $anna = User::query()->where('email', DemoRecipeSeeder::ANNA_EMAIL)->firstOrFail();
        $marek = User::query()->where('email', DemoRecipeSeeder::MAREK_EMAIL)->firstOrFail();

        $this->assertSame(UserRole::User, $anna->role);
        $this->assertSame(UserRole::User, $marek->role);
        $this->assertNotNull($anna->profile);
        $this->assertNotNull($marek->profile);
        $this->assertSame(0, User::query()->where('role', UserRole::Admin->value)->count());

        $recipes = Recipe::query()
            ->where('source_metadata->dataset', DemoRecipesData::DATASET_ID)
            ->with(['category', 'image', 'ingredients.unit', 'steps', 'tags'])
            ->get();

        $this->assertCount(24, $recipes);
        $this->assertSame(20, $recipes->where('visibility', RecipeVisibility::Public)->count());
        $this->assertSame(4, $recipes->where('visibility', RecipeVisibility::Private)->count());
        $this->assertSame(2, $recipes->where('visibility', RecipeVisibility::Private)->where('user_id', $anna->id)->count());
        $this->assertSame(2, $recipes->where('visibility', RecipeVisibility::Private)->where('user_id', $marek->id)->count());

        $coveredCategories = $recipes->pluck('category.slug')->unique()->sort()->values()->all();
        $allCategories = RecipeCategory::query()->pluck('slug')->sort()->values()->all();
        $this->assertSame($allCategories, $coveredCategories);

        $usedDimensions = $recipes
            ->flatMap(static fn (Recipe $recipe) => $recipe->ingredients->pluck('unit.dimension'))
            ->map(static fn (UnitDimension $dimension): string => $dimension->value)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $this->assertSame(['count', 'mass', 'volume'], $usedDimensions);

        $imagesCount = 0;

        foreach ($recipes as $recipe) {
            $this->assertSame(RecipeOwnerType::User, $recipe->owner_type);
            $this->assertSame(RecipeSource::Manual, $recipe->source);
            $this->assertNull($recipe->external_id);
            $this->assertNull($recipe->source_recipe_id);
            $this->assertNotEmpty($recipe->source_metadata['demo_key'] ?? null);
            $this->assertGreaterThan(0, $recipe->ingredients->count());
            $this->assertGreaterThan(0, $recipe->steps->count());

            if ($recipe->image !== null) {
                $imagesCount++;
                $this->assertSame('image/webp', $recipe->image->mime_type);
                $this->assertSame(800, $recipe->image->width);
                $this->assertSame(600, $recipe->image->height);
                $this->assertSame(DemoRecipesData::IMAGE_LICENSE, $recipe->image->license);
                $this->assertSame(DemoRecipesData::IMAGE_ATTRIBUTION, $recipe->image->attribution);
                $this->assertTrue(Storage::disk($recipe->image->disk)->exists($recipe->image->path));
            }
        }

        $this->assertSame(16, $imagesCount);
        $this->assertSame(8, $recipes->count() - $imagesCount);
        $this->assertCount(60, Ingredient::query()->get());
        $this->assertSame(58, IngredientSource::query()->where('source', UsdaCatalogWriter::SOURCE)->count());
    }

    public function test_demo_seeder_is_idempotent_and_preserves_user_edits_and_existing_accounts(): void
    {
        $existingAnna = User::factory()->create([
            'email' => DemoRecipeSeeder::ANNA_EMAIL,
            'name' => 'Anna Własne Konto',
            'role' => UserRole::User,
        ]);
        $originalPasswordHash = $existingAnna->password;

        $this->seed(DemoRecipeSeeder::class);

        $existingAnna->refresh();
        $this->assertSame('Anna Własne Konto', $existingAnna->name);
        $this->assertSame(UserRole::User, $existingAnna->role);
        $this->assertSame($originalPasswordHash, $existingAnna->password);

        $editedRecipe = Recipe::query()
            ->where('source_metadata->dataset', DemoRecipesData::DATASET_ID)
            ->where('source_metadata->demo_key', 'owsianka-banan-orzechy')
            ->firstOrFail();

        $editedRecipe->fill([
            'title' => 'Moja zmieniona owsianka',
            'visibility' => RecipeVisibility::Private,
        ])->save();

        app(RecipeImageService::class)->delete($editedRecipe);

        $snapshotCounts = [
            'users' => User::query()->count(),
            'ingredients' => Ingredient::query()->count(),
            'ingredient_sources' => IngredientSource::query()->count(),
            'recipes' => Recipe::query()->count(),
            'recipe_images' => RecipeImage::query()->count(),
            'image_files' => count(Storage::disk('recipe_images')->allFiles('recipes')),
        ];

        $this->seed(DemoRecipeSeeder::class);

        $this->assertSame($snapshotCounts['users'], User::query()->count());
        $this->assertSame($snapshotCounts['ingredients'], Ingredient::query()->count());
        $this->assertSame($snapshotCounts['ingredient_sources'], IngredientSource::query()->count());
        $this->assertSame($snapshotCounts['recipes'], Recipe::query()->count());
        $this->assertSame($snapshotCounts['recipe_images'], RecipeImage::query()->count());
        $this->assertSame($snapshotCounts['image_files'], count(Storage::disk('recipe_images')->allFiles('recipes')));

        $editedRecipe->refresh();
        $this->assertSame('Moja zmieniona owsianka', $editedRecipe->title);
        $this->assertSame(RecipeVisibility::Private, $editedRecipe->visibility);
        $this->assertNull($editedRecipe->image);
    }

    public function test_demo_seeder_refuses_to_run_outside_local_and_testing_and_requires_password(): void
    {
        $originalEnv = $this->app['env'];

        try {
            foreach (['staging', 'production'] as $environment) {
                $this->app['env'] = $environment;

                try {
                    $this->app->make(DemoRecipeSeeder::class)->run();
                    $this->fail("DemoRecipeSeeder ran in [{$environment}] environment.");
                } catch (RuntimeException $e) {
                    $this->assertStringContainsString('local', $e->getMessage());
                }
            }

            $this->app['env'] = 'testing';
            config()->set('recipes.demo.seed_password', null);

            try {
                $this->app->make(DemoRecipeSeeder::class)->run();
                $this->fail('DemoRecipeSeeder ran without DEMO_SEED_PASSWORD.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('DEMO_SEED_PASSWORD', $e->getMessage());
            }
        } finally {
            $this->app['env'] = $originalEnv;
            config()->set('recipes.demo.seed_password', self::TEST_PASSWORD);
        }

        $this->assertDatabaseCount('recipes', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_default_database_seeder_never_invokes_demo_recipe_seeder(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => DemoRecipeSeeder::ANNA_EMAIL]);
        $this->assertDatabaseMissing('users', ['email' => DemoRecipeSeeder::MAREK_EMAIL]);
        $this->assertDatabaseCount('recipes', 0);
    }

    public function test_demo_seeder_reuses_existing_usda_products_without_overwriting_nutrition_or_reactivating_inactive_ones(): void
    {
        $oats = Ingredient::query()->create([
            'name' => 'Cereals, oats, regular and quick, not fortified, dry',
            'normalized_name' => 'cereals, oats, regular and quick, not fortified, dry',
            'density_g_per_ml' => '0.400000',
            'is_active' => true,
        ]);

        $oatsSource = new IngredientSource([
            'source_name' => 'Cereals, oats, regular and quick, not fortified, dry',
            'source_version' => DemoIngredientsData::USDA_SOURCE_VERSION,
            'imported_at' => now(),
        ]);
        $oatsSource->ingredient_id = $oats->id;
        $oatsSource->source = UsdaCatalogWriter::SOURCE;
        $oatsSource->external_id = '173904';
        $oatsSource->save();

        $customNutrition = new IngredientNutrition([
            'energy_kcal' => '401.5000',
            'protein_g' => '14.2500',
            'carbohydrates_g' => '65.0000',
            'fat_g' => '7.1000',
        ]);
        $customNutrition->ingredient_id = $oats->id;
        $customNutrition->source = 'manual';
        $customNutrition->ingredient_source_id = null;
        $customNutrition->save();

        $inactiveBanana = Ingredient::query()->create([
            'name' => 'Bananas, raw',
            'normalized_name' => 'bananas, raw',
            'density_g_per_ml' => null,
            'is_active' => false,
        ]);

        $bananaSource = new IngredientSource([
            'source_name' => 'Bananas, raw',
            'source_version' => DemoIngredientsData::USDA_SOURCE_VERSION,
            'imported_at' => now(),
        ]);
        $bananaSource->ingredient_id = $inactiveBanana->id;
        $bananaSource->source = UsdaCatalogWriter::SOURCE;
        $bananaSource->external_id = '173944';
        $bananaSource->save();

        $this->seed(DemoRecipeSeeder::class);

        $this->assertSame(
            1,
            IngredientSource::query()->where('source', UsdaCatalogWriter::SOURCE)->where('external_id', '173904')->count()
        );
        $this->assertSame(
            1,
            IngredientSource::query()->where('source', UsdaCatalogWriter::SOURCE)->where('external_id', '173944')->count()
        );

        $oats->refresh();
        $oats->load('nutrition', 'aliases');
        $this->assertSame('0.400000', $oats->density_g_per_ml);
        $this->assertSame('manual', $oats->nutrition?->source);
        $this->assertSame('401.5000', $oats->nutrition?->energy_kcal);
        $this->assertTrue($oats->aliases->contains('normalized_name', 'platki owsiane'));

        $inactiveBanana->refresh();
        $this->assertFalse($inactiveBanana->is_active);
    }

    public function test_demo_dataset_integrates_with_public_catalog_scaling_nutrition_dietary_and_privacy_endpoints(): void
    {
        $this->seed(DemoRecipeSeeder::class);

        $anna = User::query()->where('email', DemoRecipeSeeder::ANNA_EMAIL)->firstOrFail();
        $marek = User::query()->where('email', DemoRecipeSeeder::MAREK_EMAIL)->firstOrFail();
        $annaHeaders = $this->bearerHeaders($anna);
        $marekHeaders = $this->bearerHeaders($marek);

        // Public catalog pagination: 20 public recipes (12 on page 1, 8 on page 2), zero private leaks.
        $page1 = $this->getJson('/api/recipes/public?page=1');
        $page1->assertOk()->assertJsonPath('data.pagination.total', 20);
        $this->assertCount(12, $page1->json('data.items'));

        $page2 = $this->getJson('/api/recipes/public?page=2');
        $page2->assertOk()->assertJsonPath('data.pagination.total', 20);
        $this->assertCount(8, $page2->json('data.items'));

        // Public dietary filters (#49/#50).
        $this->getJson('/api/recipes/public?diet=vegan')->assertOk()->assertJsonPath('data.pagination.total', 8);
        $this->getJson('/api/recipes/public?diet=vegetarian')->assertOk()->assertJsonPath('data.pagination.total', 14);
        $this->getJson('/api/recipes/public?diet=pescatarian')->assertOk()->assertJsonPath('data.pagination.total', 17);
        $this->getJson('/api/recipes/public?q=curry')->assertOk()->assertJsonPath('data.pagination.total', 1);

        // Public image delivery returns 200 WebP.
        $oatsRecipe = $this->demoRecipe('owsianka-banan-orzechy');
        $imageResponse = $this->get("/api/recipes/{$oatsRecipe->id}/image");
        $imageResponse->assertOk();
        $this->assertSame('image/webp', $imageResponse->headers->get('Content-Type'));

        // Private recipe isolation: 404 for guest and other user, 200 for owner.
        $annaPrivate = $this->demoRecipe('kulki-daktylowe-maslo-orzechowe');
        $this->getJson("/api/recipes/{$annaPrivate->id}")->assertNotFound();
        $this->withHeaders($marekHeaders)->getJson("/api/recipes/{$annaPrivate->id}")->assertNotFound();
        $this->withHeaders($annaHeaders)->getJson("/api/recipes/{$annaPrivate->id}")->assertOk();

        // Scaling (#46).
        $this->getJson("/api/recipes/{$oatsRecipe->id}/scaled?servings=4")->assertOk();

        // Nutrition statuses (#48): complete, partial (missing_unit_conversion & missing_nutrient), unavailable.
        $calculator = app(RecipeNutritionCalculator::class);
        $this->assertSame('complete', $calculator->calculate($oatsRecipe->id)->total->status->value);
        $this->assertSame('partial', $calculator->calculate($this->demoRecipe('kasza-gryczana-pieczarki')->id)->total->status->value);
        $this->assertSame('partial', $calculator->calculate($this->demoRecipe('krem-pomidorowy-bulion')->id)->total->status->value);

        $marekUnavailable = $this->demoRecipe('domowa-mieszanka-przypraw-korzenna');
        $this->assertSame('unavailable', $calculator->calculate($marekUnavailable->id)->total->status->value);

        $this->getJson("/api/recipes/{$oatsRecipe->id}/nutrition")->assertOk();
        $this->withHeaders($marekHeaders)->getJson("/api/recipes/{$marekUnavailable->id}/nutrition")->assertOk();

        // Dietary classification & personalized compatibility (#49): compatible, incompatible (incl. may_contain), unknown.
        $dietaryQuery = app(RecipeDietaryQuery::class);
        $oatsClassification = $dietaryQuery->read($oatsRecipe->id, null, false);
        $this->assertSame(DietaryPropertyStatus::MayContain, $oatsClassification['allergen:gluten']->status);

        $this->assertSame('compatible', $dietaryQuery->read($oatsRecipe->id, $anna, true)->status->value);
        $this->assertSame('incompatible', $dietaryQuery->read($oatsRecipe->id, $marek, true)->status->value);
        $this->assertSame('incompatible', $dietaryQuery->read($annaPrivate->id, $anna, true)->status->value);

        $marekUnknown = $this->demoRecipe('papryka-faszerowana-ziola-domowe');
        $this->assertSame('unknown', $dietaryQuery->read($marekUnknown->id, $marek, true)->status->value);

        $this->getJson("/api/recipes/{$oatsRecipe->id}/dietary-classification")->assertOk();
        $this->withHeaders($annaHeaders)->getJson("/api/recipes/{$oatsRecipe->id}/compatibility")->assertOk();
        $this->withHeaders($marekHeaders)->getJson("/api/recipes/{$marekUnknown->id}/compatibility")->assertOk();
    }

    private function demoRecipe(string $demoKey): Recipe
    {
        return Recipe::query()
            ->where('source_metadata->dataset', DemoRecipesData::DATASET_ID)
            ->where('source_metadata->demo_key', $demoKey)
            ->firstOrFail();
    }
}
