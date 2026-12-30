<?php

namespace Database\Seeders;

use App\Enums\DietaryPropertyStatus;
use App\Enums\DietType;
use App\Enums\NutritionGoal;
use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Enums\UserRole;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use App\Models\IngredientUnitConversion;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeImage;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Models\User;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use App\Services\Ingredients\IngredientNameNormalizer;
use App\Services\Ingredients\Usda\UsdaCatalogWriter;
use App\Services\Recipes\RecipeImageInspector;
use App\Services\Recipes\RecipeImageService;
use App\Services\Recipes\RecipeTagResolver;
use App\Services\Units\RecipeIngredientNormalizer;
use Database\Seeders\Data\DemoIngredientsData;
use Database\Seeders\Data\DemoRecipesData;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Repeatable demonstration dataset seeder for MealMind (#51).
 *
 * - Run explicitly: `php artisan db:seed --class=DemoRecipeSeeder`
 *   (never called from `DatabaseSeeder` and independent from `RecipesDataTestSeeder`).
 * - Allowed only in `local` and `testing` environments.
 * - Requires `DEMO_SEED_PASSWORD` via `config('recipes.demo.seed_password')`.
 * - Creates two regular demo users without modifying existing accounts or granting admin.
 * - Matches USDA products by `(source = 'usda_fdc', external_id)` so it stays
 *   compatible with `php artisan ingredients:import-usda` in either execution order,
 *   never overwrites existing nutrition records, and never reactivates inactive products.
 * - Writes dietary assessments exclusively through `IngredientDietaryPropertyWriter`
 *   with explicit review provenance and conflict protection.
 * - Identifies demo recipes via `recipes.source_metadata` (`dataset` + `demo_key`),
 *   keeping `owner_type = user`, `source = manual`, `external_id = null`, and
 *   `source_recipe_id = null`. Re-running skips existing demo recipes so user edits
 *   (title, ingredients, visibility, image, etc.) are never overwritten.
 */
class DemoRecipeSeeder extends Seeder
{
    public const ANNA_EMAIL = 'demo.anna@mealmind.local';

    public const MAREK_EMAIL = 'demo.marek@mealmind.local';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'DemoRecipeSeeder may only run in the "local" or "testing" environment.'
            );
        }

        $password = config('recipes.demo.seed_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException(
                'Set DEMO_SEED_PASSWORD in your environment to run DemoRecipeSeeder.'
            );
        }

        $this->call([
            UnitSeeder::class,
            RecipeCategorySeeder::class,
            DietaryPropertySeeder::class,
        ]);

        $units = $this->loadUnits();
        $categories = $this->loadCategories();
        $dietaryProperties = $this->loadDietaryProperties();

        $ingredientDefinitions = DemoIngredientsData::definitions();
        $recipeDefinitions = DemoRecipesData::definitions();

        $this->assertPrerequisites($ingredientDefinitions, $recipeDefinitions, $units, $categories, $dietaryProperties);

        $passwordHash = Hash::make($password);
        $owners = [
            'anna' => $this->ensureDemoUser(
                name: 'Anna Demo',
                email: self::ANNA_EMAIL,
                passwordHash: $passwordHash,
                profileAttributes: [
                    'diet_type' => DietType::Vegetarian->value,
                    'allergies' => ['peanuts'],
                    'intolerances' => ['lactose'],
                    'food_preferences' => ['Szybkie posiłki', 'Kuchnia śródziemnomorska'],
                    'food_restrictions' => [],
                    'nutrition_goal' => NutritionGoal::Maintain->value,
                    'daily_calorie_target' => 2000,
                    'protein_target_g' => '95.00',
                    'carbohydrate_target_g' => '230.00',
                    'fat_target_g' => '65.00',
                ],
            ),
            'marek' => $this->ensureDemoUser(
                name: 'Marek Demo',
                email: self::MAREK_EMAIL,
                passwordHash: $passwordHash,
                profileAttributes: [
                    'diet_type' => DietType::Pescatarian->value,
                    'allergies' => ['gluten'],
                    'intolerances' => [],
                    'food_preferences' => ['Wysokobiałkowe'],
                    'food_restrictions' => ['pork'],
                    'nutrition_goal' => NutritionGoal::GainMuscle->value,
                    'daily_calorie_target' => 2600,
                    'protein_target_g' => '150.00',
                    'carbohydrate_target_g' => '310.00',
                    'fat_target_g' => '80.00',
                ],
            ),
        ];

        $ingredients = $this->seedIngredients($ingredientDefinitions, $units, $dietaryProperties);

        $createdCount = 0;
        $skippedCount = 0;

        foreach ($recipeDefinitions as $definition) {
            $created = $this->seedRecipe(
                definition: $definition,
                owner: $owners[$definition['owner']],
                category: $categories[$definition['category_slug']],
                units: $units,
                ingredients: $ingredients,
            );

            if ($created) {
                $createdCount++;
            } else {
                $skippedCount++;
            }
        }

        $this->command?->info(
            "DemoRecipeSeeder finished: {$createdCount} recipes created, {$skippedCount} existing skipped."
        );
    }

    /**
     * @param  array<string, array<string, mixed>>  $ingredientDefinitions
     * @param  list<array<string, mixed>>  $recipeDefinitions
     * @param  array<string, Unit>  $units
     * @param  array<string, RecipeCategory>  $categories
     * @param  array<string, DietaryProperty>  $dietaryProperties
     */
    private function assertPrerequisites(
        array $ingredientDefinitions,
        array $recipeDefinitions,
        array $units,
        array $categories,
        array $dietaryProperties,
    ): void {
        foreach ($ingredientDefinitions as $key => $definition) {
            foreach (array_keys($definition['conversions']) as $unitCode) {
                if (! isset($units[$unitCode])) {
                    throw new RuntimeException(
                        "Missing required unit [{$unitCode}] for demo ingredient [{$key}]."
                    );
                }
            }

            foreach (array_keys($definition['dietary']) as $propertyKey) {
                if (! isset($dietaryProperties[$propertyKey])) {
                    throw new RuntimeException(
                        "Missing required dietary property [{$propertyKey}] for demo ingredient [{$key}]."
                    );
                }
            }
        }

        $seenKeys = [];

        foreach ($recipeDefinitions as $definition) {
            $demoKey = $definition['demo_key'];

            if (isset($seenKeys[$demoKey])) {
                throw new RuntimeException("Duplicate demo recipe key [{$demoKey}].");
            }
            $seenKeys[$demoKey] = true;

            if (! isset($categories[$definition['category_slug']])) {
                throw new RuntimeException(
                    "Missing required recipe category [{$definition['category_slug']}] for demo recipe [{$demoKey}]."
                );
            }

            foreach ($definition['ingredients'] as $item) {
                if (! isset($ingredientDefinitions[$item['ingredient']])) {
                    throw new RuntimeException(
                        "Unknown demo ingredient [{$item['ingredient']}] referenced by recipe [{$demoKey}]."
                    );
                }

                if (! isset($units[$item['unit']])) {
                    throw new RuntimeException(
                        "Missing required unit [{$item['unit']}] referenced by recipe [{$demoKey}]."
                    );
                }
            }

            if ($definition['image'] !== null) {
                $assetPath = $this->assetPath($definition['image']);

                if (! is_file($assetPath) || ! is_readable($assetPath)) {
                    throw new RuntimeException(
                        "Missing demo recipe image asset [{$definition['image']}] at [{$assetPath}]."
                    );
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $profileAttributes
     */
    private function ensureDemoUser(
        string $name,
        string $email,
        string $passwordHash,
        array $profileAttributes,
    ): User {
        return DB::transaction(function () use ($name, $email, $passwordHash, $profileAttributes): User {
            $existing = User::query()->where('email', $email)->first();

            if ($existing !== null) {
                $this->command?->warn("Skipped existing demo account: {$email}");

                return $existing;
            }

            $user = new User(['name' => $name, 'email' => $email]);
            $user->forceFill([
                'password' => $passwordHash,
                'role' => UserRole::User,
                'email_verified_at' => now(),
            ])->save();

            $user->profile()->create($profileAttributes);

            $this->command?->info("Created demo user account: {$email}");

            return $user;
        });
    }

    /**
     * @param  array<string, array<string, mixed>>  $definitions
     * @param  array<string, Unit>  $units
     * @param  array<string, DietaryProperty>  $dietaryProperties
     * @return array<string, Ingredient>
     */
    private function seedIngredients(array $definitions, array $units, array $dietaryProperties): array
    {
        $normalizer = app(IngredientNameNormalizer::class);
        $dietaryWriter = app(IngredientDietaryPropertyWriter::class);

        $resolved = [];

        foreach ($definitions as $key => $definition) {
            $ingredient = DB::transaction(function () use ($definition, $units, $normalizer): Ingredient {
                $ingredient = $this->findOrCreateIngredient($definition, $normalizer);

                $this->ensureAliases($ingredient, $definition, $normalizer);
                $this->ensureDensityIfMissing($ingredient, $definition['density_g_per_ml']);
                $this->ensureUnitConversions($ingredient, $definition['conversions'], $units);

                return $ingredient;
            });

            $notesMap = $definition['dietary_notes'] ?? [];

            foreach ($definition['dietary'] as $propertyKey => $statusValue) {
                $dietaryWriter->write(
                    ingredientId: $ingredient->id,
                    propertyId: $dietaryProperties[$propertyKey]->id,
                    status: DietaryPropertyStatus::from($statusValue),
                    source: DemoIngredientsData::DIETARY_REVIEW_SOURCE,
                    notes: $notesMap[$propertyKey] ?? null,
                );
            }

            $resolved[$key] = $ingredient;
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function findOrCreateIngredient(array $definition, IngredientNameNormalizer $normalizer): Ingredient
    {
        $fdcId = $definition['usda_fdc_id'];

        if ($fdcId !== null) {
            $existingSource = IngredientSource::query()
                ->where('source', UsdaCatalogWriter::SOURCE)
                ->where('external_id', $fdcId)
                ->first();

            if ($existingSource !== null) {
                return Ingredient::query()->findOrFail($existingSource->ingredient_id);
            }

            $ingredient = Ingredient::query()->create([
                'name' => $definition['name'],
                'normalized_name' => $normalizer->normalize($definition['name']),
                'description' => $definition['description'],
                'density_g_per_ml' => $definition['density_g_per_ml'],
                'is_active' => true,
            ]);

            $source = new IngredientSource([
                'source_name' => $definition['usda_source_name'],
                'source_version' => DemoIngredientsData::USDA_SOURCE_VERSION,
                'imported_at' => now(),
            ]);
            $source->ingredient_id = $ingredient->id;
            $source->source = UsdaCatalogWriter::SOURCE;
            $source->external_id = $fdcId;
            $source->save();

            if ($definition['nutrition'] !== null) {
                $nutrition = new IngredientNutrition($definition['nutrition']);
                $nutrition->ingredient_id = $ingredient->id;
                $nutrition->source = UsdaCatalogWriter::SOURCE;
                $nutrition->ingredient_source_id = $source->id;
                $nutrition->save();
            }

            return $ingredient;
        }

        $normalizedName = $normalizer->normalize($definition['name']);
        $existing = Ingredient::query()
            ->where('normalized_name', $normalizedName)
            ->whereDoesntHave('sources')
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $ingredient = Ingredient::query()->create([
            'name' => $definition['name'],
            'normalized_name' => $normalizedName,
            'description' => $definition['description'],
            'density_g_per_ml' => $definition['density_g_per_ml'],
            'is_active' => true,
        ]);

        if ($definition['nutrition'] !== null) {
            $nutrition = new IngredientNutrition($definition['nutrition']);
            $nutrition->ingredient_id = $ingredient->id;
            $nutrition->source = 'manual';
            $nutrition->ingredient_source_id = null;
            $nutrition->save();
        }

        return $ingredient;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function ensureAliases(
        Ingredient $ingredient,
        array $definition,
        IngredientNameNormalizer $normalizer,
    ): void {
        $candidates = $definition['aliases'];

        // If the ingredient was imported earlier from USDA with an English name,
        // add the Polish display name as a searchable alias.
        $candidates[] = ['name' => $definition['name'], 'locale' => 'pl'];

        // If the ingredient was created by this seeder with a Polish name,
        // add the official USDA source name as an English alias.
        if (is_string($definition['usda_source_name']) && $definition['usda_source_name'] !== '') {
            $candidates[] = ['name' => $definition['usda_source_name'], 'locale' => 'en'];
        }

        $existingNormalized = $ingredient->aliases()
            ->pluck('normalized_name')
            ->flip()
            ->all();
        $existingNormalized[$ingredient->normalized_name] = true;

        foreach ($candidates as $alias) {
            $normalized = $normalizer->normalize($alias['name']);

            if ($normalized === '' || isset($existingNormalized[$normalized])) {
                continue;
            }

            IngredientAlias::query()->create([
                'ingredient_id' => $ingredient->id,
                'name' => $alias['name'],
                'normalized_name' => $normalized,
                'locale' => $alias['locale'],
            ]);
            $existingNormalized[$normalized] = true;
        }
    }

    private function ensureDensityIfMissing(Ingredient $ingredient, ?string $density): void
    {
        if ($density === null || $ingredient->density_g_per_ml !== null) {
            return;
        }

        $ingredient->density_g_per_ml = $density;
        $ingredient->save();
    }

    /**
     * @param  array<string, string>  $conversions
     * @param  array<string, Unit>  $units
     */
    private function ensureUnitConversions(Ingredient $ingredient, array $conversions, array $units): void
    {
        foreach ($conversions as $unitCode => $gramsPerUnit) {
            $unit = $units[$unitCode];

            $exists = IngredientUnitConversion::query()
                ->where('ingredient_id', $ingredient->id)
                ->where('unit_id', $unit->id)
                ->exists();

            if ($exists) {
                continue;
            }

            $conversion = new IngredientUnitConversion([
                'grams_per_unit' => $gramsPerUnit,
                'milliliters_per_unit' => null,
                'source' => DemoIngredientsData::CONVERSION_SOURCE,
            ]);
            $conversion->ingredient_id = $ingredient->id;
            $conversion->unit_id = $unit->id;
            $conversion->save();
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  array<string, Unit>  $units
     * @param  array<string, Ingredient>  $ingredients
     */
    private function seedRecipe(
        array $definition,
        User $owner,
        RecipeCategory $category,
        array $units,
        array $ingredients,
    ): bool {
        $demoKey = $definition['demo_key'];

        $existing = Recipe::query()
            ->where('source_metadata->dataset', DemoRecipesData::DATASET_ID)
            ->where('source_metadata->demo_key', $demoKey)
            ->exists();

        if ($existing) {
            return false;
        }

        $normalizer = app(RecipeIngredientNormalizer::class);
        $tagResolver = app(RecipeTagResolver::class);
        $imageInspector = app(RecipeImageInspector::class);
        $imageService = app(RecipeImageService::class);

        $storedImage = null;

        if ($definition['image'] !== null) {
            $storedImage = $this->storeDemoImage($definition['image'], $imageInspector);
        }

        try {
            DB::transaction(function () use (
                $definition,
                $owner,
                $category,
                $units,
                $ingredients,
                $normalizer,
                $tagResolver,
                $storedImage,
            ): void {
                $recipe = new Recipe([
                    'title' => $definition['title'],
                    'description' => $definition['description'],
                    'preparation_time_minutes' => $definition['preparation_time_minutes'],
                    'servings' => $definition['servings'],
                    'category_id' => $category->id,
                    'visibility' => RecipeVisibility::from($definition['visibility']),
                    'source_metadata' => [
                        'dataset' => DemoRecipesData::DATASET_ID,
                        'demo_key' => $definition['demo_key'],
                    ],
                ]);
                $recipe->user_id = $owner->id;
                $recipe->owner_type = RecipeOwnerType::User;
                $recipe->source = RecipeSource::Manual;
                $recipe->external_id = null;
                $recipe->source_recipe_id = null;
                $recipe->save();

                foreach ($definition['ingredients'] as $index => $item) {
                    $ingredientModel = $ingredients[$item['ingredient']];
                    $unitModel = $units[$item['unit']];

                    $recipeIngredient = new RecipeIngredient([
                        'ingredient_id' => $ingredientModel->id,
                        'unit_id' => $unitModel->id,
                        'quantity' => $item['quantity'],
                        'source_ingredient_name' => null,
                        'source_quantity_text' => null,
                        'notes' => $item['notes'] ?? null,
                        'position' => $index + 1,
                    ]);
                    $recipeIngredient->recipe_id = $recipe->id;
                    $normalizer->apply($recipeIngredient);
                    $recipeIngredient->save();
                }

                foreach ($definition['steps'] as $index => $instruction) {
                    $recipe->steps()->create([
                        'position' => $index + 1,
                        'instruction' => $instruction,
                    ]);
                }

                $tags = [];

                foreach ($definition['tags'] as $label) {
                    $slug = $tagResolver->toSlug($label);

                    if ($slug !== '') {
                        $tags[] = ['name' => $label, 'slug' => $slug];
                    }
                }

                if ($tags !== []) {
                    $recipe->tags()->sync($tagResolver->resolveIds($tags));
                }

                if ($storedImage !== null) {
                    $image = new RecipeImage([
                        'disk' => $storedImage['disk'],
                        'path' => $storedImage['path'],
                        'mime_type' => $storedImage['mime_type'],
                        'size_bytes' => $storedImage['size_bytes'],
                        'width' => $storedImage['width'],
                        'height' => $storedImage['height'],
                        'source_url' => null,
                        'license' => DemoRecipesData::IMAGE_LICENSE,
                        'attribution' => DemoRecipesData::IMAGE_ATTRIBUTION,
                    ]);
                    $image->recipe_id = $recipe->id;
                    $image->save();
                }
            });
        } catch (Throwable $e) {
            if ($storedImage !== null) {
                $imageService->deleteFileQuietly($storedImage['disk'], $storedImage['path']);
            }

            throw $e;
        }

        return true;
    }

    /**
     * Validates a local demo asset with `RecipeImageInspector` and copies it
     * onto the configured `recipe_images` disk under a fresh UUID path.
     *
     * @return array{
     *     disk: string,
     *     path: string,
     *     mime_type: string,
     *     size_bytes: int,
     *     width: int,
     *     height: int
     * }
     */
    private function storeDemoImage(string $filename, RecipeImageInspector $inspector): array
    {
        $assetPath = $this->assetPath($filename);
        $uploaded = new UploadedFile($assetPath, $filename, null, null, true);
        $result = $inspector->inspect($uploaded);

        if ($result['image'] === null) {
            throw new RuntimeException(
                "Invalid demo image asset [{$filename}]: ".($result['error'] ?? 'unknown error')
            );
        }

        $meta = $result['image'];
        $diskName = (string) config('recipes.image.disk', 'recipe_images');
        $disk = Storage::disk($diskName);
        $targetPath = 'recipes/'.Str::uuid()->toString().'.'.$meta->extension;

        $stream = fopen($assetPath, 'rb');

        if ($stream === false) {
            throw new RuntimeException("Unable to open demo image asset [{$filename}].");
        }

        try {
            $written = $disk->writeStream($targetPath, $stream);

            if ($written === false) {
                throw new RuntimeException("Unable to write demo image [{$filename}] to disk [{$diskName}].");
            }
        } finally {
            fclose($stream);
        }

        return [
            'disk' => $diskName,
            'path' => $targetPath,
            'mime_type' => $meta->mimeType,
            'size_bytes' => $meta->sizeBytes,
            'width' => $meta->width,
            'height' => $meta->height,
        ];
    }

    private function assetPath(string $filename): string
    {
        return database_path('seeders/assets/demo-recipes/'.$filename);
    }

    /**
     * @return array<string, Unit>
     */
    private function loadUnits(): array
    {
        return Unit::query()->get()->keyBy('code')->all();
    }

    /**
     * @return array<string, RecipeCategory>
     */
    private function loadCategories(): array
    {
        return RecipeCategory::query()->get()->keyBy('slug')->all();
    }

    /**
     * @return array<string, DietaryProperty>
     */
    private function loadDietaryProperties(): array
    {
        return DietaryProperty::query()
            ->get()
            ->keyBy(static fn (DietaryProperty $property): string => $property->type->value.':'.$property->code)
            ->all();
    }
}
