<?php

use App\Enums\UnitDimension;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique('units_code_unique');
            $table->string('name', 100);
            $table->string('symbol', 32);
            $table->string('dimension', 32);
            $table->decimal('conversion_factor', 18, 9)->nullable();
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index('dimension', 'units_dimension_index');
        });

        $dimensions = implode(', ', array_map(
            static fn (string $value): string => "'{$value}'",
            UnitDimension::values()
        ));

        DB::statement("
            ALTER TABLE units
            ADD CONSTRAINT units_code_not_blank_check
            CHECK (code ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE units
            ADD CONSTRAINT units_name_not_blank_check
            CHECK (name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE units
            ADD CONSTRAINT units_symbol_not_blank_check
            CHECK (symbol ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE units
            ADD CONSTRAINT units_dimension_check
            CHECK (dimension IN ({$dimensions}))
        ");

        DB::statement("
            ALTER TABLE units
            ADD CONSTRAINT units_conversion_factor_positive_check
            CHECK (
                conversion_factor IS NULL
                OR (
                    conversion_factor > 0
                    AND conversion_factor < 'Infinity'::numeric
                    AND conversion_factor <> 'NaN'::numeric
                )
            )
        ");

        DB::statement('
            ALTER TABLE units
            ADD CONSTRAINT units_base_conversion_factor_check
            CHECK (NOT is_base OR (conversion_factor IS NOT NULL AND conversion_factor = 1))
        ');

        DB::statement('
            CREATE UNIQUE INDEX units_base_per_dimension_unique
            ON units (dimension)
            WHERE is_base = TRUE
        ');

        Schema::create('unit_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')
                ->constrained('units')
                ->cascadeOnDelete();
            $table->string('alias', 100);
            $table->string('normalized_alias', 100);
            $table->string('locale', 16)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(
                ['unit_id', 'normalized_alias'],
                'unit_aliases_unit_normalized_alias_unique'
            );
            $table->index('normalized_alias', 'unit_aliases_normalized_alias_index');
        });

        DB::statement("
            ALTER TABLE unit_aliases
            ADD CONSTRAINT unit_aliases_alias_not_blank_check
            CHECK (alias ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE unit_aliases
            ADD CONSTRAINT unit_aliases_normalized_alias_not_blank_check
            CHECK (normalized_alias ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE unit_aliases
            ADD CONSTRAINT unit_aliases_locale_not_blank_check
            CHECK (locale IS NULL OR locale ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_aliases');
        Schema::dropIfExists('units');
    }
};
