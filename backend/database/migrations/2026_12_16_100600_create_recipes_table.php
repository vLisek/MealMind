<?php

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('owner_type', 32)->default(RecipeOwnerType::User->value);
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->integer('preparation_time_minutes')->nullable();
            $table->integer('servings')->nullable();
            $table->foreignId('category_id')
                ->nullable()
                ->constrained('recipe_categories')
                ->restrictOnDelete();
            $table->string('visibility', 32)->default(RecipeVisibility::Private->value);
            $table->string('source', 64)->default(RecipeSource::Manual->value);
            $table->string('external_id', 255)->nullable();
            $table->foreignId('source_recipe_id')
                ->nullable()
                ->constrained('recipes')
                ->nullOnDelete();
            $table->jsonb('source_metadata')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('user_id', 'recipes_user_id_index');
            $table->index('category_id', 'recipes_category_id_index');
            $table->index('source_recipe_id', 'recipes_source_recipe_id_index');
            $table->index(['visibility', 'created_at'], 'recipes_visibility_created_at_index');
            $table->index(
                ['visibility', 'preparation_time_minutes'],
                'recipes_visibility_preparation_time_index'
            );
        });

        $ownerTypes = implode(', ', array_map(
            static fn (string $value): string => "'{$value}'",
            RecipeOwnerType::values()
        ));

        $visibilities = implode(', ', array_map(
            static fn (string $value): string => "'{$value}'",
            RecipeVisibility::values()
        ));

        $sources = implode(', ', array_map(
            static fn (string $value): string => "'{$value}'",
            RecipeSource::values()
        ));

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_owner_type_check
            CHECK (owner_type IN ({$ownerTypes}))
        ");

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_visibility_check
            CHECK (visibility IN ({$visibilities}))
        ");

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_source_check
            CHECK (source IN ({$sources}))
        ");

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_title_not_blank_check
            CHECK (title ~ '[^[:space:]]')
        ");

        DB::statement('
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_preparation_time_minutes_check
            CHECK (preparation_time_minutes IS NULL OR preparation_time_minutes >= 0)
        ');

        DB::statement('
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_servings_check
            CHECK (servings IS NULL OR servings > 0)
        ');

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_external_id_not_blank_check
            CHECK (external_id IS NULL OR external_id ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_ownership_consistency_check
            CHECK (
                (owner_type = 'user' AND user_id IS NOT NULL)
                OR (owner_type = 'system' AND user_id IS NULL AND visibility = 'public')
            )
        ");

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_source_consistency_check
            CHECK (
                (source = 'manual' AND external_id IS NULL AND source_recipe_id IS NULL)
                OR (source <> 'manual' AND external_id IS NOT NULL)
            )
        ");

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_system_no_source_recipe_check
            CHECK (owner_type <> 'system' OR source_recipe_id IS NULL)
        ");

        DB::statement('
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_source_recipe_not_self_check
            CHECK (source_recipe_id IS NULL OR source_recipe_id <> id)
        ');

        DB::statement("
            ALTER TABLE recipes
            ADD CONSTRAINT recipes_source_metadata_object_check
            CHECK (source_metadata IS NULL OR jsonb_typeof(source_metadata) = 'object')
        ");

        DB::statement("
            CREATE UNIQUE INDEX recipes_system_external_unique
            ON recipes (source, external_id)
            WHERE owner_type = 'system'
              AND external_id IS NOT NULL
        ");

        DB::statement("
            CREATE UNIQUE INDEX recipes_user_external_unique
            ON recipes (user_id, source, external_id)
            WHERE owner_type = 'user'
              AND external_id IS NOT NULL
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('recipes');
    }
};
