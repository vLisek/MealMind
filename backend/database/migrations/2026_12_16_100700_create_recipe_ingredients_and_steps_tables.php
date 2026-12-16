<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_ingredients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')
                ->constrained('recipes')
                ->cascadeOnDelete();
            $table->foreignId('ingredient_id')
                ->nullable()
                ->constrained('ingredients')
                ->restrictOnDelete();
            $table->foreignId('unit_id')
                ->nullable()
                ->constrained('units')
                ->restrictOnDelete();
            $table->decimal('quantity', 14, 6)->nullable();
            $table->decimal('normalized_quantity', 14, 6)->nullable();
            $table->foreignId('normalized_unit_id')
                ->nullable()
                ->constrained('units')
                ->restrictOnDelete();
            $table->string('source_ingredient_name', 255)->nullable();
            $table->text('source_quantity_text')->nullable();
            $table->text('notes')->nullable();
            $table->integer('position');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(
                ['recipe_id', 'position'],
                'recipe_ingredients_recipe_position_unique'
            );
            $table->index('ingredient_id', 'recipe_ingredients_ingredient_id_index');
            $table->index('unit_id', 'recipe_ingredients_unit_id_index');
            $table->index('normalized_unit_id', 'recipe_ingredients_normalized_unit_id_index');
        });

        DB::statement('
            ALTER TABLE recipe_ingredients
            ADD CONSTRAINT recipe_ingredients_position_positive_check
            CHECK (position > 0)
        ');

        DB::statement("
            ALTER TABLE recipe_ingredients
            ADD CONSTRAINT recipe_ingredients_ingredient_or_name_check
            CHECK (
                ingredient_id IS NOT NULL
                OR (source_ingredient_name IS NOT NULL AND source_ingredient_name ~ '[^[:space:]]')
            )
        ");

        DB::statement("
            ALTER TABLE recipe_ingredients
            ADD CONSTRAINT recipe_ingredients_source_name_not_blank_check
            CHECK (source_ingredient_name IS NULL OR source_ingredient_name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE recipe_ingredients
            ADD CONSTRAINT recipe_ingredients_quantity_positive_check
            CHECK (
                quantity IS NULL
                OR (
                    quantity > 0
                    AND quantity < 'Infinity'::numeric
                    AND quantity <> 'NaN'::numeric
                )
            )
        ");

        DB::statement("
            ALTER TABLE recipe_ingredients
            ADD CONSTRAINT recipe_ingredients_normalized_quantity_positive_check
            CHECK (
                normalized_quantity IS NULL
                OR (
                    normalized_quantity > 0
                    AND normalized_quantity < 'Infinity'::numeric
                    AND normalized_quantity <> 'NaN'::numeric
                )
            )
        ");

        DB::statement('
            ALTER TABLE recipe_ingredients
            ADD CONSTRAINT recipe_ingredients_normalized_pair_check
            CHECK (
                (normalized_quantity IS NULL AND normalized_unit_id IS NULL)
                OR (normalized_quantity IS NOT NULL AND normalized_unit_id IS NOT NULL)
            )
        ');

        Schema::create('recipe_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')
                ->constrained('recipes')
                ->cascadeOnDelete();
            $table->integer('position');
            $table->text('instruction');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(
                ['recipe_id', 'position'],
                'recipe_steps_recipe_position_unique'
            );
        });

        DB::statement('
            ALTER TABLE recipe_steps
            ADD CONSTRAINT recipe_steps_position_positive_check
            CHECK (position > 0)
        ');

        DB::statement("
            ALTER TABLE recipe_steps
            ADD CONSTRAINT recipe_steps_instruction_not_blank_check
            CHECK (instruction ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_steps');
        Schema::dropIfExists('recipe_ingredients');
    }
};
