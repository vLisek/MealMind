<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredient_unit_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingredient_id')
                ->constrained('ingredients')
                ->cascadeOnDelete();
            $table->foreignId('unit_id')
                ->constrained('units')
                ->restrictOnDelete();
            $table->decimal('grams_per_unit', 14, 6)->nullable();
            $table->decimal('milliliters_per_unit', 14, 6)->nullable();
            $table->string('source', 255)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(
                ['ingredient_id', 'unit_id'],
                'ingredient_unit_conversions_ingredient_unit_unique'
            );
            $table->index('unit_id', 'ingredient_unit_conversions_unit_id_index');
        });

        DB::statement('
            ALTER TABLE ingredient_unit_conversions
            ADD CONSTRAINT ingredient_unit_conversions_at_least_one_factor_check
            CHECK (grams_per_unit IS NOT NULL OR milliliters_per_unit IS NOT NULL)
        ');

        DB::statement("
            ALTER TABLE ingredient_unit_conversions
            ADD CONSTRAINT ingredient_unit_conversions_grams_positive_check
            CHECK (
                grams_per_unit IS NULL
                OR (
                    grams_per_unit > 0
                    AND grams_per_unit < 'Infinity'::numeric
                    AND grams_per_unit <> 'NaN'::numeric
                )
            )
        ");

        DB::statement("
            ALTER TABLE ingredient_unit_conversions
            ADD CONSTRAINT ingredient_unit_conversions_milliliters_positive_check
            CHECK (
                milliliters_per_unit IS NULL
                OR (
                    milliliters_per_unit > 0
                    AND milliliters_per_unit < 'Infinity'::numeric
                    AND milliliters_per_unit <> 'NaN'::numeric
                )
            )
        ");

        DB::statement("
            ALTER TABLE ingredient_unit_conversions
            ADD CONSTRAINT ingredient_unit_conversions_source_not_blank_check
            CHECK (source IS NULL OR source ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredient_unit_conversions');
    }
};
