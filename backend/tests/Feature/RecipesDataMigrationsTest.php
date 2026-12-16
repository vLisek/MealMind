<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RecipesDataMigrationsTest extends TestCase
{
    private const M03_MIGRATION_COUNT = 11;

    /**
     * @var list<string>
     */
    private const M03_TABLES = [
        'ingredients',
        'ingredient_aliases',
        'ingredient_sources',
        'ingredient_nutrition',
        'units',
        'unit_aliases',
        'ingredient_unit_conversions',
        'dietary_properties',
        'ingredient_dietary_properties',
        'recipe_categories',
        'recipe_tags',
        'recipes',
        'recipe_ingredients',
        'recipe_steps',
        'recipe_tag',
        'recipe_images',
        'recipe_ratings',
        'recipe_comments',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('migrate'));
    }

    public function test_all_m03_tables_expected_types_and_indexes_exist(): void
    {
        foreach (self::M03_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected table [{$table}] to exist.");
        }

        $expectedTypes = [
            ['ingredients', 'id', 'bigint'],
            ['ingredients', 'density_g_per_ml', 'numeric'],
            ['ingredients', 'created_at', 'timestamp with time zone'],
            ['ingredient_nutrition', 'ingredient_id', 'bigint'],
            ['ingredient_nutrition', 'energy_kcal', 'numeric'],
            ['units', 'conversion_factor', 'numeric'],
            ['ingredient_unit_conversions', 'grams_per_unit', 'numeric'],
            ['recipes', 'id', 'bigint'],
            ['recipes', 'user_id', 'bigint'],
            ['recipes', 'source_metadata', 'jsonb'],
            ['recipe_ingredients', 'quantity', 'numeric'],
            ['recipe_ingredients', 'normalized_quantity', 'numeric'],
            ['recipe_images', 'size_bytes', 'bigint'],
            ['recipe_ratings', 'rating', 'smallint'],
        ];

        foreach ($expectedTypes as [$table, $column, $dataType]) {
            $actual = DB::selectOne(
                'SELECT data_type FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?',
                [$table, $column]
            );

            $this->assertNotNull($actual, "Expected column [{$table}.{$column}] to exist.");
            $this->assertSame($dataType, $actual->data_type, "Unexpected type for [{$table}.{$column}].");
        }

        $expectedIndexes = [
            'ingredients_normalized_name_index',
            'ingredient_aliases_normalized_name_index',
            'ingredient_aliases_ingredient_normalized_name_unique',
            'ingredient_sources_source_external_id_unique',
            'ingredient_sources_ingredient_id_id_unique',
            'units_code_unique',
            'units_dimension_index',
            'units_base_per_dimension_unique',
            'unit_aliases_unit_normalized_alias_unique',
            'unit_aliases_normalized_alias_index',
            'ingredient_unit_conversions_ingredient_unit_unique',
            'ingredient_unit_conversions_unit_id_index',
            'dietary_properties_type_code_unique',
            'ingredient_dietary_properties_ingredient_property_unique',
            'ingredient_dietary_properties_property_status_index',
            'recipe_categories_slug_unique',
            'recipe_tags_slug_unique',
            'recipes_user_id_index',
            'recipes_category_id_index',
            'recipes_source_recipe_id_index',
            'recipes_visibility_created_at_index',
            'recipes_visibility_preparation_time_index',
            'recipes_system_external_unique',
            'recipes_user_external_unique',
            'recipe_ingredients_recipe_position_unique',
            'recipe_ingredients_ingredient_id_index',
            'recipe_ingredients_unit_id_index',
            'recipe_ingredients_normalized_unit_id_index',
            'recipe_steps_recipe_position_unique',
            'recipe_tag_recipe_tag_id_index',
            'recipe_images_recipe_id_unique',
            'recipe_images_disk_path_unique',
            'recipe_ratings_recipe_user_unique',
            'recipe_ratings_user_id_index',
            'recipe_comments_recipe_created_at_index',
            'recipe_comments_user_id_index',
        ];

        $existingIndexes = collect(DB::select(
            'SELECT indexname FROM pg_indexes WHERE schemaname = current_schema()'
        ))->pluck('indexname')->all();

        foreach ($expectedIndexes as $indexName) {
            $this->assertContains($indexName, $existingIndexes, "Expected PostgreSQL index [{$indexName}] to exist.");
        }

        $customRoutines = DB::select(
            'SELECT proname FROM pg_proc p
             JOIN pg_namespace n ON n.oid = p.pronamespace
             WHERE n.nspname = current_schema()'
        );
        $this->assertSame([], $customRoutines, 'Database must not define custom stored procedures or functions.');

        $customTriggers = DB::select(
            'SELECT tgname FROM pg_trigger WHERE NOT tgisinternal'
        );
        $this->assertSame([], $customTriggers, 'Database must not define custom triggers.');
    }

    public function test_m03_migrations_rollback_and_remigrate_without_affecting_existing_m02_users(): void
    {
        $user = User::factory()->create([
            'name' => 'Migration Survivor',
            'email' => 'migration-survivor-'.uniqid().'@example.com',
        ]);
        $user->profile()->create([
            'diet_type' => 'vegetarian',
            'daily_calorie_target' => 2100,
        ]);

        try {
            $this->assertSame(
                0,
                Artisan::call('migrate:rollback', ['--step' => self::M03_MIGRATION_COUNT])
            );

            foreach (self::M03_TABLES as $table) {
                $this->assertFalse(
                    Schema::hasTable($table),
                    "Expected M03 table [{$table}] to be removed on rollback."
                );
            }

            $this->assertTrue(Schema::hasTable('users'));
            $this->assertTrue(Schema::hasTable('user_profiles'));
            $this->assertDatabaseHas('users', [
                'id' => $user->id,
                'email' => $user->email,
            ]);
            $this->assertDatabaseHas('user_profiles', [
                'user_id' => $user->id,
                'diet_type' => 'vegetarian',
                'daily_calorie_target' => 2100,
            ]);

            $this->assertSame(0, Artisan::call('migrate'));

            foreach (self::M03_TABLES as $table) {
                $this->assertTrue(
                    Schema::hasTable($table),
                    "Expected M03 table [{$table}] to be recreated after re-migrating."
                );
            }

            $this->assertDatabaseHas('users', [
                'id' => $user->id,
                'name' => 'Migration Survivor',
            ]);
        } finally {
            Artisan::call('migrate');
            User::query()->whereKey($user->id)->delete();
        }
    }
}
