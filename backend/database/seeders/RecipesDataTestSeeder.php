<?php

namespace Database\Seeders;

use App\Enums\DietaryPropertyStatus;
use App\Enums\DietaryPropertyType;
use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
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
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Synthetic test data seeder for verifying the M03 Recipes & Data model.
 *
 * - Run explicitly: php artisan db:seed --class=RecipesDataTestSeeder
 * - Allowed only in "local" and "testing" environments.
 * - Idempotent: safe to re-run without duplicating records or overwriting existing user accounts.
 * - Nutritional values are explicitly synthetic test data, NOT verified USDA records.
 */
class RecipesDataTestSeeder extends Seeder
{
    public const OWNER_EMAIL = 'recipes-test-owner@mealmind.test';

    public const REVIEWER_EMAIL = 'recipes-test-reviewer@mealmind.test';

    public const SYSTEM_EXTERNAL_ID = 'test-themealdb-52772';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'RecipesDataTestSeeder may only run in the "local" or "testing" environment.'
            );
        }

        DB::transaction(function (): void {
            $owner = $this->seedTestUser('Test Recipe Owner', self::OWNER_EMAIL);
            $reviewer = $this->seedTestUser('Test Recipe Reviewer', self::REVIEWER_EMAIL);

            $units = $this->seedUnits();
            $properties = $this->seedDietaryProperties();
            $ingredients = $this->seedIngredients($units, $properties);
            $categories = $this->seedCategories();
            $tags = $this->seedTags();

            $this->seedRecipes($owner, $reviewer, $units, $ingredients, $categories, $tags);
        });
    }

    private function seedTestUser(string $name, string $email): User
    {
        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            return $existing;
        }

        $user = new User(['name' => $name, 'email' => $email]);
        $user->forceFill([
            'password' => Hash::make(Str::random(40)),
            'role' => UserRole::User,
            'email_verified_at' => now(),
        ])->save();

        $user->profile()->create([]);

        return $user;
    }

    /**
     * @return array<string, Unit>
     */
    private function seedUnits(): array
    {
        $definitions = [
            ['code' => 'g', 'name' => 'Gram', 'symbol' => 'g', 'dimension' => UnitDimension::Mass, 'conversion_factor' => '1.000000000', 'is_base' => true],
            ['code' => 'kg', 'name' => 'Kilogram', 'symbol' => 'kg', 'dimension' => UnitDimension::Mass, 'conversion_factor' => '1000.000000000', 'is_base' => false],
            ['code' => 'mg', 'name' => 'Miligram', 'symbol' => 'mg', 'dimension' => UnitDimension::Mass, 'conversion_factor' => '0.001000000', 'is_base' => false],
            ['code' => 'ml', 'name' => 'Mililitr', 'symbol' => 'ml', 'dimension' => UnitDimension::Volume, 'conversion_factor' => '1.000000000', 'is_base' => true],
            ['code' => 'l', 'name' => 'Litr', 'symbol' => 'l', 'dimension' => UnitDimension::Volume, 'conversion_factor' => '1000.000000000', 'is_base' => false],
            ['code' => 'tbsp', 'name' => 'Łyżka stołowa', 'symbol' => 'łyżka', 'dimension' => UnitDimension::Volume, 'conversion_factor' => '15.000000000', 'is_base' => false],
            ['code' => 'piece', 'name' => 'Sztuka', 'symbol' => 'szt.', 'dimension' => UnitDimension::Count, 'conversion_factor' => '1.000000000', 'is_base' => true],
            ['code' => 'dozen', 'name' => 'Tuzin', 'symbol' => 'tuzin', 'dimension' => UnitDimension::Count, 'conversion_factor' => '12.000000000', 'is_base' => false],
            ['code' => 'pinch', 'name' => 'Szczypta', 'symbol' => 'szczypta', 'dimension' => UnitDimension::Mass, 'conversion_factor' => null, 'is_base' => false],
        ];

        $units = [];

        foreach ($definitions as $definition) {
            $unit = Unit::query()->firstOrCreate(
                ['code' => $definition['code']],
                $definition
            );
            $units[$definition['code']] = $unit;
        }

        $aliases = [
            ['unit' => 'piece', 'alias' => 'szt.', 'normalized_alias' => 'szt.', 'locale' => 'pl'],
            ['unit' => 'piece', 'alias' => 'sztuka', 'normalized_alias' => 'sztuka', 'locale' => 'pl'],
            ['unit' => 'piece', 'alias' => 'pcs', 'normalized_alias' => 'pcs', 'locale' => 'en'],
            ['unit' => 'tbsp', 'alias' => 'łyżka', 'normalized_alias' => 'łyżka', 'locale' => 'pl'],
            ['unit' => 'tbsp', 'alias' => 'tablespoon', 'normalized_alias' => 'tablespoon', 'locale' => 'en'],
        ];

        foreach ($aliases as $alias) {
            $unit = $units[$alias['unit']];
            $exists = $unit->aliases()
                ->where('normalized_alias', $alias['normalized_alias'])
                ->exists();

            if (! $exists) {
                $unit->aliases()->create([
                    'alias' => $alias['alias'],
                    'normalized_alias' => $alias['normalized_alias'],
                    'locale' => $alias['locale'],
                ]);
            }
        }

        return $units;
    }

    /**
     * @return array<string, DietaryProperty>
     */
    private function seedDietaryProperties(): array
    {
        $definitions = [
            ['type' => DietaryPropertyType::Diet, 'code' => 'vegan', 'name' => 'Wegańska'],
            ['type' => DietaryPropertyType::Diet, 'code' => 'vegetarian', 'name' => 'Wegetariańska'],
            ['type' => DietaryPropertyType::Diet, 'code' => 'pescatarian', 'name' => 'Pescetariańska'],
            ['type' => DietaryPropertyType::Allergen, 'code' => 'milk', 'name' => 'Mleko'],
            ['type' => DietaryPropertyType::Allergen, 'code' => 'eggs', 'name' => 'Jaja'],
            ['type' => DietaryPropertyType::Allergen, 'code' => 'peanuts', 'name' => 'Orzeszki ziemne'],
            ['type' => DietaryPropertyType::Allergen, 'code' => 'gluten', 'name' => 'Gluten (alergen)'],
            ['type' => DietaryPropertyType::Intolerance, 'code' => 'lactose', 'name' => 'Laktoza'],
            ['type' => DietaryPropertyType::Intolerance, 'code' => 'gluten', 'name' => 'Gluten (nietolerancja)'],
            ['type' => DietaryPropertyType::Restriction, 'code' => 'pork', 'name' => 'Wieprzowina'],
        ];

        $properties = [];

        foreach ($definitions as $definition) {
            $property = DietaryProperty::query()->firstOrCreate(
                [
                    'type' => $definition['type']->value,
                    'code' => $definition['code'],
                ],
                [
                    'name' => $definition['name'],
                    'description' => 'Syntetyczny wpis testowy dla weryfikacji modelu M03.',
                ]
            );
            $properties[$definition['type']->value.':'.$definition['code']] = $property;
        }

        return $properties;
    }

    /**
     * @param  array<string, Unit>  $units
     * @param  array<string, DietaryProperty>  $properties
     * @return array<string, Ingredient>
     */
    private function seedIngredients(array $units, array $properties): array
    {
        // 1. Olive oil (test): density + full synthetic manual nutrition
        $oliveOil = Ingredient::query()->firstOrCreate(
            ['normalized_name' => 'oliwa z oliwek test'],
            [
                'name' => 'Oliwa z oliwek [TEST]',
                'description' => 'Syntetyczny produkt testowy z gęstością i danymi żywieniowymi.',
                'density_g_per_ml' => '0.920000',
                'is_active' => true,
            ]
        );
        $this->ensureAlias($oliveOil, 'Olive oil [TEST]', 'olive oil test', 'en');
        $this->ensureNutrition($oliveOil, [
            'energy_kcal' => '884.0000',
            'protein_g' => '0.0000',
            'carbohydrates_g' => '0.0000',
            'fat_g' => '100.0000',
            'source' => 'manual',
            'ingredient_source_id' => null,
        ]);
        $this->ensureDietaryProperty($oliveOil, $properties['diet:vegan'], DietaryPropertyStatus::Present);
        $this->ensureDietaryProperty($oliveOil, $properties['allergen:milk'], DietaryPropertyStatus::Absent);

        // 2. Egg (test): product-specific piece -> grams conversion + allergen
        $egg = Ingredient::query()->firstOrCreate(
            ['normalized_name' => 'jajko kurze test'],
            [
                'name' => 'Jajko kurze [TEST]',
                'description' => 'Syntetyczny produkt testowy z przelicznikiem sztuk na gramy.',
                'density_g_per_ml' => null,
                'is_active' => true,
            ]
        );
        $this->ensureUnitConversion($egg, $units['piece'], '55.000000', null);
        $this->ensureNutrition($egg, [
            'energy_kcal' => '143.0000',
            'protein_g' => '12.6000',
            'carbohydrates_g' => '0.7000',
            'fat_g' => '9.5000',
            'source' => 'manual',
            'ingredient_source_id' => null,
        ]);
        $this->ensureDietaryProperty($egg, $properties['diet:vegan'], DietaryPropertyStatus::Absent);
        $this->ensureDietaryProperty($egg, $properties['diet:vegetarian'], DietaryPropertyStatus::Present);
        $this->ensureDietaryProperty($egg, $properties['allergen:eggs'], DietaryPropertyStatus::Present);

        // 3. Salt (test): confirmed zero nutrition values (not NULL)
        $salt = Ingredient::query()->firstOrCreate(
            ['normalized_name' => 'sol kuchenna test'],
            [
                'name' => 'Sól kuchenna [TEST]',
                'description' => 'Syntetyczny produkt testowy z potwierdzonymi zerowymi wartościami odżywczymi.',
                'density_g_per_ml' => null,
                'is_active' => true,
            ]
        );
        $this->ensureNutrition($salt, [
            'energy_kcal' => '0.0000',
            'protein_g' => '0.0000',
            'carbohydrates_g' => '0.0000',
            'fat_g' => '0.0000',
            'source' => 'manual',
            'ingredient_source_id' => null,
        ]);

        // 4. Tomato (test): external synthetic source + incomplete nutrition (NULL macros)
        $tomato = Ingredient::query()->firstOrCreate(
            ['normalized_name' => 'pomidor test'],
            [
                'name' => 'Pomidor [TEST]',
                'description' => 'Syntetyczny produkt testowy z niekompletnymi danymi żywieniowymi.',
                'density_g_per_ml' => null,
                'is_active' => true,
            ]
        );
        $tomatoSource = IngredientSource::query()
            ->where('source', 'synthetic_test_source')
            ->where('external_id', 'test-tomato-001')
            ->first();

        if ($tomatoSource === null) {
            $tomatoSource = new IngredientSource([
                'source_name' => 'Tomato raw [SYNTHETIC TEST]',
                'source_version' => 'test-v1',
                'imported_at' => now(),
            ]);
            $tomatoSource->forceFill([
                'ingredient_id' => $tomato->id,
                'source' => 'synthetic_test_source',
                'external_id' => 'test-tomato-001',
            ])->save();
        }

        $this->ensureNutrition($tomato, [
            'energy_kcal' => '18.0000',
            'protein_g' => '0.9000',
            'carbohydrates_g' => null,
            'fat_g' => null,
            'source' => 'synthetic_test_source',
            'ingredient_source_id' => $tomatoSource->id,
        ]);

        // 5. Fresh basil (test): no nutrition record at all + unknown dietary status
        $basil = Ingredient::query()->firstOrCreate(
            ['normalized_name' => 'bazylia swieza test'],
            [
                'name' => 'Bazylia świeża [TEST]',
                'description' => 'Syntetyczny produkt testowy bez danych żywieniowych.',
                'density_g_per_ml' => null,
                'is_active' => true,
            ]
        );
        $this->ensureDietaryProperty($basil, $properties['allergen:peanuts'], DietaryPropertyStatus::Unknown);

        return [
            'olive_oil' => $oliveOil,
            'egg' => $egg,
            'salt' => $salt,
            'tomato' => $tomato,
            'basil' => $basil,
        ];
    }

    /**
     * @return array<string, RecipeCategory>
     */
    private function seedCategories(): array
    {
        $definitions = [
            ['slug' => 'sniadania-test', 'name' => 'Śniadania [TEST]', 'description' => 'Kategoria testowa śniadań.'],
            ['slug' => 'obiady-test', 'name' => 'Obiady [TEST]', 'description' => 'Kategoria testowa obiadów.'],
        ];

        $categories = [];

        foreach ($definitions as $definition) {
            $categories[$definition['slug']] = RecipeCategory::query()->firstOrCreate(
                ['slug' => $definition['slug']],
                $definition
            );
        }

        return $categories;
    }

    /**
     * @return array<string, RecipeTag>
     */
    private function seedTags(): array
    {
        $definitions = [
            ['slug' => 'szybkie-test', 'name' => 'Szybkie [TEST]'],
            ['slug' => 'domowe-test', 'name' => 'Domowe [TEST]'],
        ];

        $tags = [];

        foreach ($definitions as $definition) {
            $tags[$definition['slug']] = RecipeTag::query()->firstOrCreate(
                ['slug' => $definition['slug']],
                $definition
            );
        }

        return $tags;
    }

    /**
     * @param  array<string, Unit>  $units
     * @param  array<string, Ingredient>  $ingredients
     * @param  array<string, RecipeCategory>  $categories
     * @param  array<string, RecipeTag>  $tags
     */
    private function seedRecipes(
        User $owner,
        User $reviewer,
        array $units,
        array $ingredients,
        array $categories,
        array $tags
    ): void {
        // 1. Public user recipe
        $publicRecipe = Recipe::query()
            ->where('user_id', $owner->id)
            ->where('owner_type', RecipeOwnerType::User->value)
            ->where('source', RecipeSource::Manual->value)
            ->where('title', 'Jajecznica z pomidorami [TEST PUBLIC]')
            ->first();

        if ($publicRecipe === null) {
            $publicRecipe = new Recipe([
                'title' => 'Jajecznica z pomidorami [TEST PUBLIC]',
                'description' => 'Syntetyczny przepis publiczny użytkownika.',
                'preparation_time_minutes' => 10,
                'servings' => 2,
                'category_id' => $categories['sniadania-test']->id,
                'visibility' => RecipeVisibility::Public,
            ]);
            $publicRecipe->forceFill([
                'user_id' => $owner->id,
                'owner_type' => RecipeOwnerType::User,
                'source' => RecipeSource::Manual,
            ])->save();
        }

        $this->ensureRecipeIngredient($publicRecipe, 1, [
            'ingredient_id' => $ingredients['egg']->id,
            'unit_id' => $units['piece']->id,
            'quantity' => '3.000000',
            'normalized_quantity' => '165.000000',
            'normalized_unit_id' => $units['g']->id,
        ]);
        $this->ensureRecipeIngredient($publicRecipe, 2, [
            'ingredient_id' => $ingredients['olive_oil']->id,
            'unit_id' => $units['tbsp']->id,
            'quantity' => '1.000000',
            'normalized_quantity' => '15.000000',
            'normalized_unit_id' => $units['ml']->id,
        ]);
        $this->ensureRecipeIngredient($publicRecipe, 3, [
            'ingredient_id' => $ingredients['tomato']->id,
            'unit_id' => $units['g']->id,
            'quantity' => '120.000000',
            'normalized_quantity' => '120.000000',
            'normalized_unit_id' => $units['g']->id,
        ]);
        $this->ensureRecipeStep($publicRecipe, 1, 'Rozgrzej oliwę na patelni.');
        $this->ensureRecipeStep($publicRecipe, 2, 'Dodaj pomidory i jajka, smaż do ścięcia.');
        $publicRecipe->tags()->syncWithoutDetaching([
            $tags['szybkie-test']->id,
            $tags['domowe-test']->id,
        ]);
        $this->ensureRecipeImage($publicRecipe, 'recipes/test/public-scrambled-eggs.jpg');

        if (! RecipeRating::query()->where('recipe_id', $publicRecipe->id)->where('user_id', $reviewer->id)->exists()) {
            $rating = new RecipeRating(['rating' => 5]);
            $rating->forceFill([
                'recipe_id' => $publicRecipe->id,
                'user_id' => $reviewer->id,
            ])->save();
        }

        $commentText = 'Testowy komentarz do publicznego przepisu.';
        if (! RecipeComment::query()->where('recipe_id', $publicRecipe->id)->where('user_id', $reviewer->id)->where('content', $commentText)->exists()) {
            $comment = new RecipeComment(['content' => $commentText]);
            $comment->forceFill([
                'recipe_id' => $publicRecipe->id,
                'user_id' => $reviewer->id,
            ])->save();
        }

        // 2. Private user recipe with an unrecognized (off-catalog) ingredient
        $privateRecipe = Recipe::query()
            ->where('user_id', $owner->id)
            ->where('owner_type', RecipeOwnerType::User->value)
            ->where('source', RecipeSource::Manual->value)
            ->where('title', 'Sałatka domowa ze składnikiem spoza katalogu [TEST PRIVATE]')
            ->first();

        if ($privateRecipe === null) {
            $privateRecipe = new Recipe([
                'title' => 'Sałatka domowa ze składnikiem spoza katalogu [TEST PRIVATE]',
                'description' => 'Syntetyczny przepis prywatny ze składnikiem opisowym.',
                'preparation_time_minutes' => 5,
                'servings' => 1,
                'category_id' => $categories['obiady-test']->id,
                'visibility' => RecipeVisibility::Private,
            ]);
            $privateRecipe->forceFill([
                'user_id' => $owner->id,
                'owner_type' => RecipeOwnerType::User,
                'source' => RecipeSource::Manual,
            ])->save();
        }

        $this->ensureRecipeIngredient($privateRecipe, 1, [
            'ingredient_id' => $ingredients['tomato']->id,
            'unit_id' => $units['g']->id,
            'quantity' => '150.000000',
            'normalized_quantity' => '150.000000',
            'normalized_unit_id' => $units['g']->id,
        ]);
        $this->ensureRecipeIngredient($privateRecipe, 2, [
            'ingredient_id' => null,
            'unit_id' => null,
            'quantity' => null,
            'normalized_quantity' => null,
            'normalized_unit_id' => null,
            'source_ingredient_name' => 'Domowa mieszanka ziół [TEST]',
            'source_quantity_text' => 'Do smaku',
        ]);
        $this->ensureRecipeStep($privateRecipe, 1, 'Pokrój pomidora i wymieszaj z domową mieszanką ziół.');

        // 3. System catalog recipe (TheMealDB synthetic)
        $systemRecipe = Recipe::query()
            ->where('owner_type', RecipeOwnerType::System->value)
            ->where('source', RecipeSource::TheMealDb->value)
            ->where('external_id', self::SYSTEM_EXTERNAL_ID)
            ->first();

        if ($systemRecipe === null) {
            $systemRecipe = new Recipe([
                'title' => 'System Catalog Tomato Bowl [TEST SYSTEM]',
                'description' => 'Syntetyczny przepis katalogowy (systemowy).',
                'preparation_time_minutes' => null,
                'servings' => null,
                'category_id' => $categories['obiady-test']->id,
                'visibility' => RecipeVisibility::Public,
                'source_metadata' => [
                    'dataset' => 'synthetic_test_data',
                    'original_category' => 'Miscellaneous',
                ],
            ]);
            $systemRecipe->forceFill([
                'user_id' => null,
                'owner_type' => RecipeOwnerType::System,
                'source' => RecipeSource::TheMealDb,
                'external_id' => self::SYSTEM_EXTERNAL_ID,
                'source_recipe_id' => null,
            ])->save();
        }

        $this->ensureRecipeIngredient($systemRecipe, 1, [
            'ingredient_id' => $ingredients['tomato']->id,
            'unit_id' => $units['g']->id,
            'quantity' => '200.000000',
            'normalized_quantity' => '200.000000',
            'normalized_unit_id' => $units['g']->id,
        ]);
        $this->ensureRecipeIngredient($systemRecipe, 2, [
            'ingredient_id' => $ingredients['basil']->id,
            'unit_id' => $units['pinch']->id,
            'quantity' => '1.000000',
            'normalized_quantity' => null,
            'normalized_unit_id' => null,
        ]);
        $this->ensureRecipeStep($systemRecipe, 1, 'Połącz pomidory ze świeżą bazylią.');
        $this->ensureRecipeImage($systemRecipe, 'recipes/test/system-tomato-bowl.jpg');

        // 4. Independent user copy of the system recipe
        $userCopy = Recipe::query()
            ->where('owner_type', RecipeOwnerType::User->value)
            ->where('user_id', $owner->id)
            ->where('source', RecipeSource::TheMealDb->value)
            ->where('external_id', self::SYSTEM_EXTERNAL_ID)
            ->first();

        if ($userCopy === null) {
            $userCopy = new Recipe([
                'title' => 'Moja kopia Tomato Bowl [TEST COPY]',
                'description' => 'Niezależna kopia przepisu systemowego należąca do użytkownika.',
                'preparation_time_minutes' => 15,
                'servings' => 2,
                'category_id' => $categories['obiady-test']->id,
                'visibility' => RecipeVisibility::Private,
                'source_metadata' => [
                    'dataset' => 'synthetic_test_data',
                    'copied_from_catalog' => true,
                ],
            ]);
            $userCopy->forceFill([
                'user_id' => $owner->id,
                'owner_type' => RecipeOwnerType::User,
                'source' => RecipeSource::TheMealDb,
                'external_id' => self::SYSTEM_EXTERNAL_ID,
                'source_recipe_id' => $systemRecipe->id,
            ])->save();
        }

        $this->ensureRecipeIngredient($userCopy, 1, [
            'ingredient_id' => $ingredients['tomato']->id,
            'unit_id' => $units['g']->id,
            'quantity' => '250.000000',
            'normalized_quantity' => '250.000000',
            'normalized_unit_id' => $units['g']->id,
        ]);
        $this->ensureRecipeIngredient($userCopy, 2, [
            'ingredient_id' => $ingredients['salt']->id,
            'unit_id' => $units['g']->id,
            'quantity' => '2.000000',
            'normalized_quantity' => '2.000000',
            'normalized_unit_id' => $units['g']->id,
        ]);
        $this->ensureRecipeStep($userCopy, 1, 'Pokrój pomidory i dopraw solą według własnej kopii przepisu.');
        $this->ensureRecipeImage($userCopy, 'recipes/test/user-copy-tomato-bowl.jpg');
    }

    private function ensureAlias(Ingredient $ingredient, string $name, string $normalizedName, ?string $locale): void
    {
        if (IngredientAlias::query()->where('ingredient_id', $ingredient->id)->where('normalized_name', $normalizedName)->exists()) {
            return;
        }

        $ingredient->aliases()->create([
            'name' => $name,
            'normalized_name' => $normalizedName,
            'locale' => $locale,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ensureNutrition(Ingredient $ingredient, array $attributes): void
    {
        if (IngredientNutrition::query()->where('ingredient_id', $ingredient->id)->exists()) {
            return;
        }

        $nutrition = new IngredientNutrition([
            'energy_kcal' => $attributes['energy_kcal'],
            'protein_g' => $attributes['protein_g'],
            'carbohydrates_g' => $attributes['carbohydrates_g'],
            'fat_g' => $attributes['fat_g'],
        ]);
        $nutrition->forceFill([
            'ingredient_id' => $ingredient->id,
            'source' => $attributes['source'],
            'ingredient_source_id' => $attributes['ingredient_source_id'],
        ])->save();
    }

    private function ensureUnitConversion(
        Ingredient $ingredient,
        Unit $unit,
        ?string $gramsPerUnit,
        ?string $millilitersPerUnit
    ): void {
        if (IngredientUnitConversion::query()->where('ingredient_id', $ingredient->id)->where('unit_id', $unit->id)->exists()) {
            return;
        }

        $conversion = new IngredientUnitConversion([
            'grams_per_unit' => $gramsPerUnit,
            'milliliters_per_unit' => $millilitersPerUnit,
            'source' => 'synthetic_test_data',
        ]);
        $conversion->forceFill([
            'ingredient_id' => $ingredient->id,
            'unit_id' => $unit->id,
        ])->save();
    }

    private function ensureDietaryProperty(
        Ingredient $ingredient,
        DietaryProperty $property,
        DietaryPropertyStatus $status
    ): void {
        if (IngredientDietaryProperty::query()->where('ingredient_id', $ingredient->id)->where('dietary_property_id', $property->id)->exists()) {
            return;
        }

        $record = new IngredientDietaryProperty([
            'status' => $status,
            'source' => 'synthetic_test_data',
        ]);
        $record->forceFill([
            'ingredient_id' => $ingredient->id,
            'dietary_property_id' => $property->id,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ensureRecipeIngredient(Recipe $recipe, int $position, array $attributes): void
    {
        if (RecipeIngredient::query()->where('recipe_id', $recipe->id)->where('position', $position)->exists()) {
            return;
        }

        $recipe->ingredients()->create(array_merge($attributes, [
            'position' => $position,
        ]));
    }

    private function ensureRecipeStep(Recipe $recipe, int $position, string $instruction): void
    {
        if (RecipeStep::query()->where('recipe_id', $recipe->id)->where('position', $position)->exists()) {
            return;
        }

        $recipe->steps()->create([
            'position' => $position,
            'instruction' => $instruction,
        ]);
    }

    private function ensureRecipeImage(Recipe $recipe, string $path): void
    {
        if (RecipeImage::query()->where('recipe_id', $recipe->id)->exists()) {
            return;
        }

        $recipe->image()->create([
            'disk' => 'local',
            'path' => $path,
            'mime_type' => 'image/jpeg',
            'size_bytes' => 102400,
            'width' => 1200,
            'height' => 800,
            'source_url' => null,
            'license' => 'Synthetic Test Asset',
            'attribution' => 'MealMind Test Seeder',
        ]);
    }
}
