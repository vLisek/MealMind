<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredients', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 255);
            $table->string('normalized_name', 255);
            $table->text('description')->nullable();
            $table->decimal('density_g_per_ml', 12, 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('normalized_name', 'ingredients_normalized_name_index');
        });

        DB::statement("
            ALTER TABLE ingredients
            ADD CONSTRAINT ingredients_name_not_blank_check
            CHECK (name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE ingredients
            ADD CONSTRAINT ingredients_normalized_name_not_blank_check
            CHECK (normalized_name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE ingredients
            ADD CONSTRAINT ingredients_density_positive_check
            CHECK (
                density_g_per_ml IS NULL
                OR (
                    density_g_per_ml > 0
                    AND density_g_per_ml < 'Infinity'::numeric
                    AND density_g_per_ml <> 'NaN'::numeric
                )
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredients');
    }
};
