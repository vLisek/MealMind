<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredient_aliases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingredient_id')
                ->constrained('ingredients')
                ->cascadeOnDelete();
            $table->string('name', 255);
            $table->string('normalized_name', 255);
            $table->string('locale', 16)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(
                ['ingredient_id', 'normalized_name'],
                'ingredient_aliases_ingredient_normalized_name_unique'
            );
            $table->index('normalized_name', 'ingredient_aliases_normalized_name_index');
        });

        DB::statement("
            ALTER TABLE ingredient_aliases
            ADD CONSTRAINT ingredient_aliases_name_not_blank_check
            CHECK (name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE ingredient_aliases
            ADD CONSTRAINT ingredient_aliases_normalized_name_not_blank_check
            CHECK (normalized_name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE ingredient_aliases
            ADD CONSTRAINT ingredient_aliases_locale_not_blank_check
            CHECK (locale IS NULL OR locale ~ '[^[:space:]]')
        ");

        Schema::create('ingredient_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ingredient_id')
                ->constrained('ingredients')
                ->cascadeOnDelete();
            $table->string('source', 64);
            $table->string('external_id', 255);
            $table->string('source_name', 255)->nullable();
            $table->string('source_version', 255)->nullable();
            $table->timestampTz('source_updated_at')->nullable();
            $table->timestampTz('imported_at')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(
                ['source', 'external_id'],
                'ingredient_sources_source_external_id_unique'
            );
            $table->unique(
                ['ingredient_id', 'id', 'source'],
                'ingredient_sources_ingredient_id_id_source_unique'
            );
        });

        DB::statement("
            ALTER TABLE ingredient_sources
            ADD CONSTRAINT ingredient_sources_source_not_blank_check
            CHECK (source ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE ingredient_sources
            ADD CONSTRAINT ingredient_sources_external_id_not_blank_check
            CHECK (external_id ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('ingredient_sources');
        Schema::dropIfExists('ingredient_aliases');
    }
};
