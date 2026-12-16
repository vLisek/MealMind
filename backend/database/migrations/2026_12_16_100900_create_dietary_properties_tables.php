<?php

use App\Enums\DietaryPropertyStatus;
use App\Enums\DietaryPropertyType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dietary_properties', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 32);
            $table->string('code', 100);
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(['type', 'code'], 'dietary_properties_type_code_unique');
        });

        $types = implode(', ', array_map(
            static fn (string $value): string => "'{$value}'",
            DietaryPropertyType::values()
        ));

        DB::statement("
            ALTER TABLE dietary_properties
            ADD CONSTRAINT dietary_properties_type_check
            CHECK (type IN ({$types}))
        ");

        DB::statement("
            ALTER TABLE dietary_properties
            ADD CONSTRAINT dietary_properties_code_not_blank_check
            CHECK (code ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE dietary_properties
            ADD CONSTRAINT dietary_properties_name_not_blank_check
            CHECK (name ~ '[^[:space:]]')
        ");

        Schema::create('ingredient_dietary_properties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingredient_id')
                ->constrained('ingredients')
                ->cascadeOnDelete();
            $table->foreignId('dietary_property_id')
                ->constrained('dietary_properties')
                ->restrictOnDelete();
            $table->string('status', 32);
            $table->string('source', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(
                ['ingredient_id', 'dietary_property_id'],
                'ingredient_dietary_properties_ingredient_property_unique'
            );
            $table->index(
                ['dietary_property_id', 'status'],
                'ingredient_dietary_properties_property_status_index'
            );
        });

        $statuses = implode(', ', array_map(
            static fn (string $value): string => "'{$value}'",
            DietaryPropertyStatus::values()
        ));

        DB::statement("
            ALTER TABLE ingredient_dietary_properties
            ADD CONSTRAINT ingredient_dietary_properties_status_check
            CHECK (status IN ({$statuses}))
        ");

        DB::statement("
            ALTER TABLE ingredient_dietary_properties
            ADD CONSTRAINT ingredient_dietary_properties_source_not_blank_check
            CHECK (source IS NULL OR source ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredient_dietary_properties');
        Schema::dropIfExists('dietary_properties');
    }
};
