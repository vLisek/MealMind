<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredient_nutrition', function (Blueprint $table): void {
            $table->foreignId('ingredient_id')
                ->primary()
                ->constrained('ingredients')
                ->cascadeOnDelete();
            $table->decimal('energy_kcal', 12, 4)->nullable();
            $table->decimal('protein_g', 12, 4)->nullable();
            $table->decimal('carbohydrates_g', 12, 4)->nullable();
            $table->decimal('fat_g', 12, 4)->nullable();
            $table->string('source', 64);
            $table->unsignedBigInteger('ingredient_source_id')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('ingredient_source_id', 'ingredient_nutrition_ingredient_source_id_index');
        });

        DB::statement('
            ALTER TABLE ingredient_nutrition
            ADD CONSTRAINT ingredient_nutrition_source_belongs_to_ingredient_foreign
            FOREIGN KEY (ingredient_id, ingredient_source_id)
            REFERENCES ingredient_sources (ingredient_id, id)
            ON DELETE NO ACTION
        ');

        DB::statement("
            ALTER TABLE ingredient_nutrition
            ADD CONSTRAINT ingredient_nutrition_source_not_blank_check
            CHECK (btrim(source) <> '')
        ");

        DB::statement("
            ALTER TABLE ingredient_nutrition
            ADD CONSTRAINT ingredient_nutrition_external_source_requires_reference_check
            CHECK (source = 'manual' OR ingredient_source_id IS NOT NULL)
        ");

        foreach (['energy_kcal', 'protein_g', 'carbohydrates_g', 'fat_g'] as $column) {
            DB::statement("
                ALTER TABLE ingredient_nutrition
                ADD CONSTRAINT ingredient_nutrition_{$column}_non_negative_check
                CHECK (
                    {$column} IS NULL
                    OR (
                        {$column} >= 0
                        AND {$column} < 'Infinity'::numeric
                        AND {$column} <> 'NaN'::numeric
                    )
                )
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredient_nutrition');
    }
};
