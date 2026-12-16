<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique('recipe_categories_slug_unique');
            $table->text('description')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });

        DB::statement("
            ALTER TABLE recipe_categories
            ADD CONSTRAINT recipe_categories_name_not_blank_check
            CHECK (name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE recipe_categories
            ADD CONSTRAINT recipe_categories_slug_not_blank_check
            CHECK (slug ~ '[^[:space:]]')
        ");

        Schema::create('recipe_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('slug', 100)->unique('recipe_tags_slug_unique');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });

        DB::statement("
            ALTER TABLE recipe_tags
            ADD CONSTRAINT recipe_tags_name_not_blank_check
            CHECK (name ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE recipe_tags
            ADD CONSTRAINT recipe_tags_slug_not_blank_check
            CHECK (slug ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_tags');
        Schema::dropIfExists('recipe_categories');
    }
};
