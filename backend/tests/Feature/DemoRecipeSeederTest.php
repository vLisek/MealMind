<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus;
use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Enums\UnitDimension;
use App\Enums\UserRole;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeImage;
use App\Models\RecipeIngredient;
use App\Models\User;
use App\Services\Dietary\RecipeDietaryQuery;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use App\Services\Ingredients\Usda\UsdaCatalogWriter;
use App\Services\Recipes\RecipeImageService;
use App\Services\Recipes\RecipeNutritionCalculator;
use Database\Seeders\Data\DemoIngredientsData;
use Database\Seeders\Data\DemoRecipesData;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoRecipeSeeder;
use Database\Seeders\DietaryPropertySeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Symfony\Component\Process\Process;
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

    public function test_demo_seeder_populates_complete_dataset_with_conservative_dietary_evidence_and_verified_sources(): void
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
        $this->assertSame(59, IngredientSource::query()->where('source', UsdaCatalogWriter::SOURCE)->count());

        $this->assertSame(
            1,
            IngredientSource::query()
                ->where('source', DemoIngredientsData::DEMO_SOURCE)
                ->where('external_id', DemoRecipesData::DATASET_ID.':homemade_herb_blend')
                ->count()
        );

        // Verify Polish UTF-8 encoding (including celery) with no corrupted '?' characters.
        $celerySource = IngredientSource::query()
            ->where('source', UsdaCatalogWriter::SOURCE)
            ->where('external_id', '169988')
            ->firstOrFail();
        $celery = Ingredient::query()->findOrFail($celerySource->ingredient_id);
        $this->assertSame('Seler naciowy świeży', $celery->name);
        $this->assertSame('Świeże łodygi selera naciowego (USDA SR Legacy).', $celery->description);

        foreach (Ingredient::query()->get() as $ingredient) {
            $this->assertStringNotContainsString('?', $ingredient->name);
            $this->assertStringNotContainsString('?', (string) $ingredient->description);
        }

        // No undocumented allergen/intolerance `absent` or speculative `may_contain` assessments in shared catalog.
        $this->assertSame(
            0,
            IngredientDietaryProperty::query()
                ->whereHas('dietaryProperty', static fn ($q) => $q->whereIn('type', ['allergen', 'intolerance']))
                ->whereIn('status', [DietaryPropertyStatus::Absent->value, DietaryPropertyStatus::MayContain->value])
                ->count()
        );

        // Greek yogurt (170894) has no volumetric portion in USDA food_portion.csv -> density remains null.
        $yogurtSource = IngredientSource::query()
            ->where('source', UsdaCatalogWriter::SOURCE)
            ->where('external_id', '170894')
            ->firstOrFail();
        $yogurt = Ingredient::query()->findOrFail($yogurtSource->ingredient_id);
        $this->assertNull($yogurt->density_g_per_ml);

        // All dietary assessments point to the documented review section in docs/demo-dataset.md.
        $this->assertTrue(
            IngredientDietaryProperty::query()
                ->where('source', '<>', DemoIngredientsData::DIETARY_REVIEW_SOURCE)
                ->doesntExist()
        );
    }

    public function test_demo_seeder_is_idempotent_and_preserves_user_edits_and_later_deactivations(): void
    {
        $this->seed(DemoRecipeSeeder::class);

        $editedRecipe = $this->demoRecipe('owsianka-banan-orzechy');
        $editedRecipe->fill([
            'title' => 'Moja zmieniona owsianka',
            'visibility' => RecipeVisibility::Private,
        ])->save();

        app(RecipeImageService::class)->delete($editedRecipe);

        // Deactivating a USDA ingredient after recipes already exist does not break idempotency
        // and never reactivates the ingredient on subsequent runs.
        $bananaSource = IngredientSource::query()
            ->where('source', UsdaCatalogWriter::SOURCE)
            ->where('external_id', '173944')
            ->firstOrFail();
        $banana = Ingredient::query()->findOrFail($bananaSource->ingredient_id);
        $banana->forceFill(['is_active' => false])->save();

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

        $banana->refresh();
        $this->assertFalse($banana->is_active);
    }

    public function test_demo_seeder_refuses_to_run_outside_local_and_testing_via_direct_or_cli_env_override_and_requires_password(): void
    {
        $originalEnv = $this->app['env'];
        $originalConfigEnv = config('app.env');

        try {
            foreach (['staging', 'production'] as $environment) {
                $this->app['env'] = $environment;
                config()->set('app.env', $environment);

                try {
                    $this->app->make(DemoRecipeSeeder::class)->run();
                    $this->fail("DemoRecipeSeeder ran in [{$environment}] environment.");
                } catch (RuntimeException $e) {
                    $this->assertStringContainsString('local', $e->getMessage());
                }
            }

            $this->app['env'] = 'testing';
            config()->set('app.env', 'testing');
            config()->set('recipes.demo.seed_password', null);

            try {
                $this->app->make(DemoRecipeSeeder::class)->run();
                $this->fail('DemoRecipeSeeder ran without DEMO_SEED_PASSWORD.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('DEMO_SEED_PASSWORD', $e->getMessage());
            }
        } finally {
            $this->app['env'] = $originalEnv;
            config()->set('app.env', $originalConfigEnv);
            config()->set('recipes.demo.seed_password', self::TEST_PASSWORD);
        }

        // CLI path: `APP_ENV=production` combined with Artisan `--env=local` must be refused.
        $cliOverride = new Process(
            [PHP_BINARY, base_path('artisan'), 'db:seed', '--class=DemoRecipeSeeder', '--env=local', '--force'],
            base_path(),
            $this->subprocessEnv('production'),
        );
        $cliOverride->run();

        $this->assertNotSame(0, $cliOverride->getExitCode());
        $this->assertStringContainsString('--env', $cliOverride->getOutput().$cliOverride->getErrorOutput());
        $this->assertDatabaseCount('recipes', 0);
        $this->assertDatabaseCount('users', 0);
    }

    public function test_demo_seeder_refuses_to_attach_recipes_to_colliding_existing_accounts(): void
    {
        $collidingAdmin = User::factory()->admin()->create([
            'email' => DemoRecipeSeeder::ANNA_EMAIL,
            'name' => 'Istniejący Admin',
        ]);

        try {
            $this->seed(DemoRecipeSeeder::class);
            $this->fail('DemoRecipeSeeder attached recipes to colliding admin account.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Refusing to attach demo recipes', $e->getMessage());
        }

        $this->assertDatabaseCount('recipes', 0);
        $this->assertSame(0, count(Storage::disk('recipe_images')->allFiles('recipes')));
        $collidingAdmin->delete();

        $collidingOtherUser = User::factory()->create([
            'email' => DemoRecipeSeeder::ANNA_EMAIL,
            'name' => 'Inny Użytkownik',
            'role' => UserRole::User,
            'password' => 'DifferentUserPassword123!',
        ]);
        $originalPasswordHash = $collidingOtherUser->password;

        try {
            $this->seed(DemoRecipeSeeder::class);
            $this->fail('DemoRecipeSeeder attached recipes to colliding pre-existing standard user.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Refusing to attach demo recipes', $e->getMessage());
        }

        $collidingOtherUser->refresh();
        $this->assertSame('Inny Użytkownik', $collidingOtherUser->name);
        $this->assertSame($originalPasswordHash, $collidingOtherUser->password);
        $this->assertDatabaseCount('recipes', 0);
        $this->assertSame(0, Recipe::query()->where('user_id', $collidingOtherUser->id)->count());
    }

    public function test_demo_seeder_preserves_conflicting_documented_dietary_assessment_without_blocking_reruns(): void
    {
        $this->seed(DietaryPropertySeeder::class);

        $oats = Ingredient::query()->create([
            'name' => 'Cereals, oats, regular and quick, not fortified, dry',
            'normalized_name' => 'cereals, oats, regular and quick, not fortified, dry',
            'is_active' => true,
        ]);

        $source = new IngredientSource([
            'source_name' => 'Cereals, oats, regular and quick, not fortified, dry',
            'source_version' => DemoIngredientsData::USDA_SOURCE_VERSION,
            'imported_at' => now(),
        ]);
        $source->ingredient_id = $oats->id;
        $source->source = UsdaCatalogWriter::SOURCE;
        $source->external_id = '173904';
        $source->save();

        $vegan = DietaryProperty::query()
            ->where('type', 'diet')
            ->where('code', 'vegan')
            ->sole();

        app(IngredientDietaryPropertyWriter::class)->write(
            ingredientId: $oats->id,
            propertyId: $vegan->id,
            status: DietaryPropertyStatus::Absent,
            source: 'label:custom-oats-review',
            notes: 'Pre-existing documented assessment.',
        );

        $this->seed(DemoRecipeSeeder::class);
        $this->seed(DemoRecipeSeeder::class);

        $this->assertSame(24, Recipe::query()->count());

        $preserved = IngredientDietaryProperty::query()
            ->where('ingredient_id', $oats->id)
            ->where('dietary_property_id', $vegan->id)
            ->sole();

        $this->assertSame(DietaryPropertyStatus::Absent, $preserved->status);
        $this->assertSame('label:custom-oats-review', $preserved->source);
    }

    public function test_demo_seeder_does_not_mutate_or_reuse_unrelated_manual_ingredient_with_same_name(): void
    {
        $foreignManual = Ingredient::query()->create([
            'name' => 'Mieszanka ziół śródziemnomorskich domowa',
            'normalized_name' => 'mieszanka ziol srodziemnomorskich domowa',
            'description' => 'Własny produkt innego użytkownika.',
            'density_g_per_ml' => '0.450000',
            'is_active' => true,
        ]);

        $foreignNutrition = new IngredientNutrition([
            'energy_kcal' => '250.0000',
            'protein_g' => '10.0000',
            'carbohydrates_g' => '40.0000',
            'fat_g' => '5.0000',
        ]);
        $foreignNutrition->ingredient_id = $foreignManual->id;
        $foreignNutrition->source = 'manual';
        $foreignNutrition->ingredient_source_id = null;
        $foreignNutrition->save();

        $this->seed(DemoRecipeSeeder::class);
        $this->seed(DemoRecipeSeeder::class);

        $foreignManual->refresh();
        $foreignManual->load('aliases', 'nutrition', 'recipeIngredients');

        $this->assertSame('Własny produkt innego użytkownika.', $foreignManual->description);
        $this->assertSame('0.450000', $foreignManual->density_g_per_ml);
        $this->assertSame('250.0000', $foreignManual->nutrition?->energy_kcal);
        $this->assertCount(0, $foreignManual->aliases);
        $this->assertCount(0, $foreignManual->recipeIngredients);

        // Exactly two manual products share the normalized name: the untouched foreign one and the demo one.
        $this->assertSame(
            2,
            Ingredient::query()
                ->where('normalized_name', 'mieszanka ziol srodziemnomorskich domowa')
                ->count()
        );
    }

    public function test_demo_seeder_remains_idempotent_after_unlinking_non_usda_demo_product_from_all_recipes(): void
    {
        $this->seed(DemoRecipeSeeder::class);

        $herbSource = IngredientSource::query()
            ->where('source', DemoIngredientsData::DEMO_SOURCE)
            ->where('external_id', DemoRecipesData::DATASET_ID.':homemade_herb_blend')
            ->firstOrFail();
        $herbBlend = Ingredient::query()->findOrFail($herbSource->ingredient_id);

        // Simulate a user removing the ingredient from every demo recipe and renaming it.
        RecipeIngredient::query()->where('ingredient_id', $herbBlend->id)->delete();
        $herbBlend->fill([
            'name' => 'Moja przemianowana mieszanka ziół',
            'normalized_name' => 'moja przemianowana mieszanka ziol',
        ])->save();

        $this->assertSame(0, RecipeIngredient::query()->where('ingredient_id', $herbBlend->id)->count());

        // Re-running the seeder repeatedly must not create duplicate ingredient copies.
        $this->seed(DemoRecipeSeeder::class);
        $this->seed(DemoRecipeSeeder::class);

        $this->assertSame(60, Ingredient::query()->count());
        $this->assertSame(
            1,
            IngredientSource::query()
                ->where('source', DemoIngredientsData::DEMO_SOURCE)
                ->where('external_id', DemoRecipesData::DATASET_ID.':homemade_herb_blend')
                ->count()
        );
        $this->assertSame('Moja przemianowana mieszanka ziół', $herbBlend->fresh()->name);

        // Even if a demo recipe is later deleted and recreated, it re-attaches the same product ID.
        $pepperRecipe = $this->demoRecipe('papryka-faszerowana-ziola-domowe');
        $pepperRecipe->delete();

        $this->seed(DemoRecipeSeeder::class);

        $this->assertSame(60, Ingredient::query()->count());
        $recreatedPepper = $this->demoRecipe('papryka-faszerowana-ziola-domowe');
        $this->assertTrue(
            $recreatedPepper->ingredients()->where('ingredient_id', $herbBlend->id)->exists()
        );
    }

    public function test_demo_seeder_blocks_on_in_flight_deactivation_and_aborts_atomically_when_committed(): void
    {
        $isolatedRoot = $this->createIsolatedImagesDirectory();
        $isolatedDisk = Storage::build([
            'driver' => 'local',
            'root' => $isolatedRoot,
            'throw' => true,
        ]);

        $banana = Ingredient::query()->create([
            'name' => 'Bananas, raw',
            'normalized_name' => 'bananas, raw',
            'is_active' => true,
        ]);

        $bananaSource = new IngredientSource([
            'source_name' => 'Bananas, raw',
            'source_version' => DemoIngredientsData::USDA_SOURCE_VERSION,
            'imported_at' => now(),
        ]);
        $bananaSource->ingredient_id = $banana->id;
        $bananaSource->source = UsdaCatalogWriter::SOURCE;
        $bananaSource->external_id = '173944';
        $bananaSource->save();

        $process = $this->makeIsolatedSeederProcess($isolatedRoot);
        $observedLockWait = false;

        try {
            // Simulate an in-flight admin deactivation holding the `ingredients` row lock.
            DB::beginTransaction();
            $lockedBanana = Ingredient::query()->lockForUpdate()->findOrFail($banana->id);
            $lockedBanana->forceFill(['is_active' => false])->save();

            $process->start();

            $deadline = microtime(true) + 10.0;
            while (microtime(true) < $deadline && $process->isRunning()) {
                $waiting = DB::selectOne(
                    'SELECT 1 AS blocked FROM pg_locks WHERE NOT granted AND pg_backend_pid() = ANY(pg_blocking_pids(pid)) LIMIT 1'
                );

                if ($waiting !== null) {
                    $observedLockWait = true;
                    break;
                }

                usleep(50_000);
            }

            // Commit the deactivation while the seeder is blocked on the row lock.
            DB::commit();
            $process->wait();

            $this->assertTrue(
                $observedLockWait,
                'Expected DemoRecipeSeeder to block on the PostgreSQL row lock for ingredients. Output: '.$process->getOutput().$process->getErrorOutput()
            );
            $this->assertNotSame(0, $process->getExitCode());
            $this->assertStringContainsString('inactive', $process->getOutput().$process->getErrorOutput());

            $banana->refresh();
            $this->assertFalse($banana->is_active);
            $this->assertDatabaseCount('recipes', 0);
            $this->assertDatabaseCount('recipe_images', 0);
            $this->assertSame([], $isolatedDisk->allFiles('recipes'));
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            if ($process->isRunning()) {
                $process->stop(3);
            }

            File::deleteDirectory($isolatedRoot);
        }
    }

    public function test_demo_seeder_reuses_active_usda_product_without_overwriting_nutrition_and_refuses_inactive_usda_product_for_new_recipes(): void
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

        // Inactive product must abort atomically without reactivating it or creating new recipes/files.
        try {
            $this->seed(DemoRecipeSeeder::class);
            $this->fail('DemoRecipeSeeder attached an inactive USDA ingredient to new recipes.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('inactive', $e->getMessage());
        }

        $inactiveBanana->refresh();
        $this->assertFalse($inactiveBanana->is_active);
        $this->assertDatabaseCount('recipes', 0);
        $this->assertSame(0, count(Storage::disk('recipe_images')->allFiles('recipes')));

        // Once reactivated by an admin, seeding succeeds and preserves existing oats nutrition & density.
        $inactiveBanana->forceFill(['is_active' => true])->save();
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
    }

    public function test_demo_seeder_cleans_up_partial_and_earlier_image_files_on_stream_write_failure(): void
    {
        $realDisk = Storage::disk('recipe_images');
        $writeCalls = 0;

        $failingDisk = Mockery::mock($realDisk)->makePartial();
        $failingDisk->shouldReceive('writeStream')
            ->andReturnUsing(static function (string $path, $resource) use ($realDisk, &$writeCalls): bool {
                $writeCalls++;

                if ($writeCalls === 1) {
                    return $realDisk->writeStream($path, $resource);
                }

                // Simulate a partial file written to disk before an I/O failure interrupts writeStream().
                $realDisk->put($path, 'partial-corrupted-bytes');

                throw new RuntimeException('Simulated mid-stream storage failure.');
            });

        Storage::extend('failing_demo_images', static fn () => $failingDisk);
        config()->set('filesystems.disks.failing_demo_images', ['driver' => 'failing_demo_images']);
        config()->set('recipes.image.disk', 'failing_demo_images');

        try {
            $this->seed(DemoRecipeSeeder::class);
            $this->fail('DemoRecipeSeeder succeeded despite image writeStream failure.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Simulated mid-stream storage failure.', $e->getMessage());
        } finally {
            config()->set('recipes.image.disk', 'recipe_images');
        }

        $this->assertSame(2, $writeCalls);
        $this->assertDatabaseCount('recipes', 0);
        $this->assertDatabaseCount('recipe_images', 0);
        $this->assertSame([], $realDisk->allFiles('recipes'));
    }

    public function test_concurrent_demo_seeder_executions_do_not_duplicate_recipes_or_images(): void
    {
        $isolatedRoot = $this->createIsolatedImagesDirectory();
        $isolatedDisk = Storage::build([
            'driver' => 'local',
            'root' => $isolatedRoot,
            'throw' => true,
        ]);

        $first = $this->makeIsolatedSeederProcess($isolatedRoot);
        $second = $this->makeIsolatedSeederProcess($isolatedRoot);

        try {
            $first->start();
            $second->start();

            $first->wait();
            $second->wait();

            $this->assertSame(0, $first->getExitCode(), $first->getOutput().$first->getErrorOutput());
            $this->assertSame(0, $second->getExitCode(), $second->getOutput().$second->getErrorOutput());

            $this->assertSame(
                24,
                Recipe::query()->where('source_metadata->dataset', DemoRecipesData::DATASET_ID)->count()
            );

            $images = RecipeImage::query()->get();
            $this->assertCount(16, $images);
            $this->assertCount(16, $isolatedDisk->allFiles('recipes'));

            foreach ($images as $image) {
                $this->assertSame('recipe_images', $image->disk);
                $this->assertTrue($isolatedDisk->exists($image->path));
            }
        } finally {
            if ($first->isRunning()) {
                $first->stop(3);
            }

            if ($second->isRunning()) {
                $second->stop(3);
            }

            File::deleteDirectory($isolatedRoot);
        }
    }

    public function test_default_database_seeder_never_invokes_demo_recipe_seeder(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => DemoRecipeSeeder::ANNA_EMAIL]);
        $this->assertDatabaseMissing('users', ['email' => DemoRecipeSeeder::MAREK_EMAIL]);
        $this->assertDatabaseCount('recipes', 0);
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

        // Public dietary filters (#49/#50): only recipes with verified diet evidence match.
        $this->getJson('/api/recipes/public?diet=vegan')->assertOk()->assertJsonPath('data.pagination.total', 8);
        $this->getJson('/api/recipes/public?diet=vegetarian')->assertOk()->assertJsonPath('data.pagination.total', 11);
        $this->getJson('/api/recipes/public?diet=pescatarian')->assertOk()->assertJsonPath('data.pagination.total', 13);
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

        // Nutrition statuses (#48): complete, partial (missing_unit_conversion & missing_nutrition), unavailable.
        $calculator = app(RecipeNutritionCalculator::class);
        $this->assertSame('complete', $calculator->calculate($oatsRecipe->id)->total->status->value);
        $this->assertSame('complete', $calculator->calculate($this->demoRecipe('krem-pomidorowy-bulion')->id)->total->status->value);
        $this->assertSame('partial', $calculator->calculate($this->demoRecipe('kasza-gryczana-pieczarki')->id)->total->status->value);
        $this->assertSame('partial', $calculator->calculate($this->demoRecipe('papryka-faszerowana-ziola-domowe')->id)->total->status->value);

        $marekUnavailable = $this->demoRecipe('domowa-mieszanka-przypraw-korzenna');
        $this->assertSame('unavailable', $calculator->calculate($marekUnavailable->id)->total->status->value);

        $this->getJson("/api/recipes/{$oatsRecipe->id}/nutrition")->assertOk();
        $this->withHeaders($marekHeaders)->getJson("/api/recipes/{$marekUnavailable->id}/nutrition")->assertOk();

        // Dietary classification & personalized compatibility (#49): compatible, incompatible, unknown.
        $dietaryQuery = app(RecipeDietaryQuery::class);
        $oatsClassification = $dietaryQuery->read($oatsRecipe->id, null, false);
        $this->assertSame(DietaryPropertyStatus::Unknown, $oatsClassification['allergen:gluten']->status);

        $breadSalmon = $this->demoRecipe('tosty-awokado-losos');
        $greekSalad = $this->demoRecipe('salatka-grecka-feta-oliwki');
        $porkDish = $this->demoRecipe('schab-duszony-jablka');

        $this->assertSame('compatible', $dietaryQuery->read($oatsRecipe->id, $anna, true)->status->value);
        $this->assertSame('incompatible', $dietaryQuery->read($porkDish->id, $anna, true)->status->value);
        $this->assertSame('unknown', $dietaryQuery->read($greekSalad->id, $anna, true)->status->value);

        $this->assertSame('incompatible', $dietaryQuery->read($breadSalmon->id, $marek, true)->status->value);
        $this->assertSame('incompatible', $dietaryQuery->read($porkDish->id, $marek, true)->status->value);
        $this->assertSame('unknown', $dietaryQuery->read($oatsRecipe->id, $marek, true)->status->value);

        $marekUnknown = $this->demoRecipe('papryka-faszerowana-ziola-domowe');
        $this->assertSame('unknown', $dietaryQuery->read($marekUnknown->id, $marek, true)->status->value);

        $this->getJson("/api/recipes/{$oatsRecipe->id}/dietary-classification")->assertOk();
        $this->withHeaders($annaHeaders)->getJson("/api/recipes/{$oatsRecipe->id}/compatibility")->assertOk();
        $this->withHeaders($marekHeaders)->getJson("/api/recipes/{$breadSalmon->id}/compatibility")->assertOk();
    }

    private function createIsolatedImagesDirectory(): string
    {
        $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR
            .'mealmind-demo-seeder-'.Str::uuid()->toString();

        File::makeDirectory($path, 0777, true);

        return $path;
    }

    /**
     * Runs `DemoRecipeSeeder` in a separate PHP process with its own PostgreSQL
     * connection while pointing the `recipe_images` disk to an isolated temporary
     * directory so the test never reads or deletes shared application files.
     */
    private function makeIsolatedSeederProcess(string $isolatedRoot): Process
    {
        $script = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();

            config()->set([
                'recipes.image.disk' => 'recipe_images',
                'filesystems.disks.recipe_images' => [
                    'driver' => 'local',
                    'root' => getenv('DEMO_TEST_IMAGES_ROOT'),
                    'throw' => true,
                ],
            ]);
            Illuminate\Support\Facades\Storage::forgetDisk('recipe_images');

            try {
                $status = $kernel->call('db:seed', [
                    '--class' => Database\Seeders\DemoRecipeSeeder::class,
                    '--force' => true,
                ]);
                echo $kernel->output();
                exit($status);
            } catch (Throwable $e) {
                fwrite(STDERR, $e->getMessage().PHP_EOL);
                exit(1);
            }
            PHP;

        return new Process(
            [PHP_BINARY, '-r', $script],
            base_path(),
            array_merge($this->subprocessEnv('testing'), [
                'DEMO_TEST_IMAGES_ROOT' => $isolatedRoot,
            ]),
        );
    }

    /**
     * @return array<string, string>
     */
    private function subprocessEnv(string $appEnv): array
    {
        $db = config('database.connections.pgsql');

        return [
            'APP_ENV' => $appEnv,
            'DB_CONNECTION' => 'pgsql',
            'DB_HOST' => (string) $db['host'],
            'DB_PORT' => (string) $db['port'],
            'DB_DATABASE' => (string) $db['database'],
            'DB_USERNAME' => (string) $db['username'],
            'DB_PASSWORD' => (string) $db['password'],
            'DEMO_SEED_PASSWORD' => self::TEST_PASSWORD,
        ];
    }

    private function demoRecipe(string $demoKey): Recipe
    {
        return Recipe::query()
            ->where('source_metadata->dataset', DemoRecipesData::DATASET_ID)
            ->where('source_metadata->demo_key', $demoKey)
            ->firstOrFail();
    }
}
