<?php

namespace Tests\Feature;

use App\Enums\DietaryPropertyStatus;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use App\Models\User;
use App\Services\Ingredients\IngredientDietaryPropertyWriter;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Concerns\AssertsDatabaseRejections;
use Tests\TestCase;

class RecipesDataMigrationsTest extends TestCase
{
    use AssertsDatabaseRejections;

    /**
     * @var list<string>
     */
    private const M01_M02_MIGRATIONS = [
        'database/migrations/0001_01_01_000000_create_users_table.php',
        'database/migrations/0001_01_01_000001_create_cache_table.php',
        'database/migrations/0001_01_01_000002_create_jobs_table.php',
        'database/migrations/2026_12_03_200000_create_task_runs_table.php',
        'database/migrations/2026_12_05_100000_add_security_fields_to_users_table.php',
        'database/migrations/2026_12_05_100100_create_user_profiles_table.php',
        'database/migrations/2026_12_05_220000_create_auth_sessions_table.php',
        'database/migrations/2026_12_05_220100_create_auth_refresh_tokens_table.php',
        'database/migrations/2026_12_06_100000_add_user_id_to_task_runs_table.php',
        'database/migrations/2026_12_07_100000_create_user_two_factors_table.php',
        'database/migrations/2026_12_07_100100_create_two_factor_recovery_codes_table.php',
        'database/migrations/2026_12_07_100200_create_auth_challenges_table.php',
    ];

    /**
     * @var list<string>
     */
    private const M03_MIGRATIONS = [
        'database/migrations/2026_12_16_100000_create_ingredients_table.php',
        'database/migrations/2026_12_16_100100_create_ingredient_aliases_and_sources_tables.php',
        'database/migrations/2026_12_16_100200_create_ingredient_nutrition_table.php',
        'database/migrations/2026_12_16_100300_create_units_and_unit_aliases_tables.php',
        'database/migrations/2026_12_16_100400_create_ingredient_unit_conversions_table.php',
        'database/migrations/2026_12_16_100500_create_recipe_categories_and_tags_tables.php',
        'database/migrations/2026_12_16_100600_create_recipes_table.php',
        'database/migrations/2026_12_16_100700_create_recipe_ingredients_and_steps_tables.php',
        'database/migrations/2026_12_16_100800_create_recipe_tag_and_recipe_images_tables.php',
        'database/migrations/2026_12_16_100900_create_dietary_properties_tables.php',
        'database/migrations/2026_12_16_101000_create_recipe_ratings_and_comments_tables.php',
    ];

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
            'ingredient_sources_ingredient_id_id_source_unique',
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
        $originalDefault = DB::getDefaultConnection();
        $this->assertSame('mealmind_test', DB::connection($originalDefault)->getDatabaseName());

        $schema = 'm03_migration_test_'.bin2hex(random_bytes(6));
        $isolatedConnection = 'pgsql_m03_migration_isolated';

        $baseConfig = config("database.connections.{$originalDefault}");
        $this->assertIsArray($baseConfig);

        DB::connection($originalDefault)->statement("CREATE SCHEMA \"{$schema}\"");

        try {
            config([
                "database.connections.{$isolatedConnection}" => array_merge($baseConfig, [
                    'search_path' => $schema,
                ]),
            ]);
            DB::purge($isolatedConnection);

            DB::setDefaultConnection($isolatedConnection);
            config(['database.default' => $isolatedConnection]);

            $currentSchema = DB::connection($isolatedConnection)->selectOne('SELECT current_schema() AS schema');
            $this->assertSame($schema, $currentSchema->schema);

            $searchPath = DB::connection($isolatedConnection)->selectOne('SHOW search_path');
            $this->assertSame($schema, trim((string) $searchPath->search_path, '"'));

            // 1. Initialize only M01/M02 schema in the isolated schema and persist an existing user + profile
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => $isolatedConnection,
                '--path' => self::M01_M02_MIGRATIONS,
            ]));

            $this->assertTrue(Schema::connection($isolatedConnection)->hasTable('users'));
            $this->assertTrue(Schema::connection($isolatedConnection)->hasTable('user_profiles'));
            foreach (self::M03_TABLES as $table) {
                $this->assertFalse(
                    Schema::connection($isolatedConnection)->hasTable($table),
                    "Did not expect M03 table [{$table}] before running #44 migrations."
                );
            }

            $user = User::factory()->create([
                'name' => 'Migration Survivor',
                'email' => 'migration-survivor-'.uniqid().'@example.com',
            ]);
            $user->profile()->create([
                'diet_type' => 'vegetarian',
                'daily_calorie_target' => 2100,
            ]);

            // 2. Run exactly the 11 #44 migrations
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => $isolatedConnection,
                '--path' => self::M03_MIGRATIONS,
            ]));

            foreach (self::M03_TABLES as $table) {
                $this->assertTrue(
                    Schema::connection($isolatedConnection)->hasTable($table),
                    "Expected M03 table [{$table}] to exist after running #44 migrations."
                );
            }

            $this->assertSame(
                count(self::M01_M02_MIGRATIONS) + count(self::M03_MIGRATIONS),
                DB::connection($isolatedConnection)->table('migrations')->count()
            );
            $this->assertDatabaseHas('users', [
                'id' => $user->id,
                'email' => $user->email,
            ], $isolatedConnection);
            $this->assertDatabaseHas('user_profiles', [
                'user_id' => $user->id,
                'diet_type' => 'vegetarian',
                'daily_calorie_target' => 2100,
            ], $isolatedConnection);

            // 3. Roll back exclusively the #44 batch in reverse dependency order
            $this->assertSame(0, Artisan::call('migrate:rollback', [
                '--database' => $isolatedConnection,
                '--path' => self::M03_MIGRATIONS,
            ]));

            foreach (self::M03_TABLES as $table) {
                $this->assertFalse(
                    Schema::connection($isolatedConnection)->hasTable($table),
                    "Expected M03 table [{$table}] to be removed on rollback."
                );
            }

            $this->assertSame(
                count(self::M01_M02_MIGRATIONS),
                DB::connection($isolatedConnection)->table('migrations')->count()
            );
            $this->assertTrue(Schema::connection($isolatedConnection)->hasTable('users'));
            $this->assertTrue(Schema::connection($isolatedConnection)->hasTable('user_profiles'));
            $this->assertTrue(Schema::connection($isolatedConnection)->hasTable('auth_sessions'));
            $this->assertTrue(Schema::connection($isolatedConnection)->hasTable('user_two_factors'));
            $this->assertDatabaseHas('users', [
                'id' => $user->id,
                'email' => $user->email,
            ], $isolatedConnection);
            $this->assertDatabaseHas('user_profiles', [
                'user_id' => $user->id,
                'diet_type' => 'vegetarian',
                'daily_calorie_target' => 2100,
            ], $isolatedConnection);

            // 4. Re-run #44 migrations and confirm schema + M02 data integrity
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => $isolatedConnection,
                '--path' => self::M03_MIGRATIONS,
            ]));

            foreach (self::M03_TABLES as $table) {
                $this->assertTrue(
                    Schema::connection($isolatedConnection)->hasTable($table),
                    "Expected M03 table [{$table}] to be recreated after re-migrating."
                );
            }

            $this->assertSame(
                count(self::M01_M02_MIGRATIONS) + count(self::M03_MIGRATIONS),
                DB::connection($isolatedConnection)->table('migrations')->count()
            );
            $this->assertDatabaseHas('users', [
                'id' => $user->id,
                'name' => 'Migration Survivor',
            ], $isolatedConnection);
            $this->assertDatabaseHas('user_profiles', [
                'user_id' => $user->id,
                'diet_type' => 'vegetarian',
                'daily_calorie_target' => 2100,
            ], $isolatedConnection);
            $this->assertDietaryUpgradeMatchesFreshInstallation($isolatedConnection, $originalDefault);
        } finally {
            DB::setDefaultConnection($originalDefault);
            config(['database.default' => $originalDefault]);
            app('migrator')->setConnection($originalDefault);
            DB::purge($isolatedConnection);
            config(["database.connections.{$isolatedConnection}" => null]);
            DB::connection($originalDefault)->statement("DROP SCHEMA IF EXISTS \"{$schema}\" CASCADE");
        }
    }

    private function assertDietaryUpgradeMatchesFreshInstallation(string $upgraded, string $original): void
    {
        $property = DietaryProperty::factory()->allergen()->create();
        $legacy = IngredientDietaryProperty::factory()->for($property)->absent()->create(['source' => null]);
        $before = $legacy->refresh()->getAttributes();
        $this->assertDatabaseRejects(
            fn () => $legacy->update(['status' => 'may_contain', 'source' => 'test:label']),
            self::SQLSTATE_CHECK_VIOLATION,
        );

        $this->assertSame(0, Artisan::call('migrate', ['--database' => $upgraded]));
        $this->assertSame($before, array_intersect_key($legacy->refresh()->getAttributes(), $before));
        $this->assertDatabaseRejects(
            fn () => $legacy->update(['notes' => 'Still missing a source.']),
            self::SQLSTATE_CHECK_VIOLATION,
        );
        $writer = app(IngredientDietaryPropertyWriter::class);
        $writer->correct($writer->readForCorrection($legacy->id), DietaryPropertyStatus::MayContain, 'test:label', 'Reviewed the replacement label.');
        $this->assertSame('may_contain', $legacy->fresh()->status->value);
        $this->assertDietaryRollbackLeavesHistoryAndSchemaIntact(DB::connection($upgraded));

        $fresh = 'pgsql_dietary_fresh';
        $schema = 'dietary_fresh_'.bin2hex(random_bytes(6));
        DB::connection($original)->statement("CREATE SCHEMA \"{$schema}\"");
        try {
            config(["database.connections.{$fresh}" => array_replace(config("database.connections.{$original}"), ['search_path' => $schema])]);
            $this->assertSame(0, Artisan::call('migrate', ['--database' => $fresh]));
            $this->assertSame($this->dietarySchema(DB::connection($fresh)), $this->dietarySchema(DB::connection($upgraded)));
            $this->assertDietaryRollbackBlocksInsertsBetweenSteps($fresh);
        } finally {
            DB::purge($fresh);
            config(["database.connections.{$fresh}" => null]);
            DB::connection($original)->statement("DROP SCHEMA \"{$schema}\" CASCADE");
        }
    }

    private function assertDietaryRollbackBlocksInsertsBetweenSteps(string $connection): void
    {
        $contender = 'pgsql_dietary_rollback_contender';
        config(["database.connections.{$contender}" => config("database.connections.{$connection}")]);
        $ingredient = Ingredient::factory()->connection($connection)->create();
        $property = DietaryProperty::factory()->connection($connection)->allergen()->create();
        $insert = fn () => DB::connection($contender)->table('ingredient_dietary_properties')->insert([
            'ingredient_id' => $ingredient->id,
            'dietary_property_id' => $property->id,
            'status' => 'may_contain',
            'source' => 'test:label',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $insertState = null;
        $failBetweenSteps = true;
        app('events')->listen(MigrationStarted::class, function (MigrationStarted $event) use ($contender, $insert, &$insertState, &$failBetweenSteps): void {
            if ($event->method !== 'down' || $event->name !== '2026_12_27_100100_enforce_dietary_assessment_integrity') {
                return;
            }

            try {
                DB::connection($contender)->transaction(function () use ($contender, $insert): void {
                    DB::connection($contender)->statement("SET LOCAL lock_timeout = '500ms'");
                    $insert();
                });
                $insertState = 'inserted';
            } catch (QueryException $exception) {
                $insertState = $exception->getCode();
            }
            if ($failBetweenSteps) {
                throw new RuntimeException('Simulated failure between dietary rollback steps.');
            }
        });

        try {
            $database = DB::connection($connection);
            $schema = $this->dietarySchema($database);
            $migrations = $database->table('migrations')->orderBy('id')->pluck('migration')->all();
            try {
                Artisan::call('migrate:rollback', ['--database' => $connection, '--step' => 3]);
                $this->fail('The simulated interruption should stop the rollback.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Simulated failure between dietary rollback steps.', $exception->getMessage());
            }
            $this->assertSame('55P03', $insertState, 'The independent insert must wait until the rollback completes.');
            $this->assertSame($schema, $this->dietarySchema($database));
            $this->assertSame($migrations, $database->table('migrations')->orderBy('id')->pluck('migration')->all());

            $failBetweenSteps = false;
            $insertState = null;
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--database' => $connection, '--step' => 3]));
            $this->assertSame('55P03', $insertState, 'The independent insert must wait for the rollback guard.');
            $this->assertFalse(Schema::connection($connection)->hasTable('ingredient_dietary_property_corrections'));
            $this->assertFalse(Schema::connection($connection)->hasColumn('ingredient_dietary_properties', 'requires_may_contain'));
            $this->assertSame(0, $database->table('migrations')->where('migration', 'like', '2026_12_27_100%')->count());

            try {
                $insert();
                $this->fail('The restored status constraint should reject may_contain.');
            } catch (QueryException $exception) {
                $this->assertSame(self::SQLSTATE_CHECK_VIOLATION, $exception->getCode());
            }
        } finally {
            DB::purge($contender);
            config(["database.connections.{$contender}" => null]);
        }
    }

    private function assertDietaryRollbackLeavesHistoryAndSchemaIntact(Connection $connection): void
    {
        $schema = $this->dietarySchema($connection);
        $history = (array) $connection->table('ingredient_dietary_property_corrections')->sole();
        $migrations = $connection->table('migrations')->orderBy('id')->pluck('migration')->all();
        try {
            Artisan::call('migrate:rollback', ['--database' => $connection->getName(), '--step' => 3]);
            $this->fail('The three-step rollback should have been blocked.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Dietary assessment rollback blocked: may_contain assessments still exist.', $exception->getMessage());
        }

        $this->assertSame($schema, $this->dietarySchema($connection));
        $this->assertSame($history, (array) $connection->table('ingredient_dietary_property_corrections')->sole());
        $this->assertSame($migrations, $connection->table('migrations')->orderBy('id')->pluck('migration')->all());
    }

    private function dietarySchema(Connection $connection): array
    {
        return array_map(static fn (object $row): array => (array) $row, $connection->select("
            SELECT relname, conname, pg_get_constraintdef(pg_constraint.oid) AS definition
            FROM pg_constraint
            JOIN pg_class ON pg_class.oid = conrelid
            JOIN pg_namespace ON pg_namespace.oid = pg_class.relnamespace
            WHERE nspname = current_schema()
                AND relname IN ('dietary_properties', 'ingredient_dietary_properties', 'ingredient_dietary_property_corrections')
            UNION ALL
            SELECT table_name, column_name, generation_expression
            FROM information_schema.columns
            WHERE table_schema = current_schema()
                AND table_name IN ('dietary_properties', 'ingredient_dietary_properties')
                AND is_generated = 'ALWAYS'
            ORDER BY 1, 2
        "));
    }
}
