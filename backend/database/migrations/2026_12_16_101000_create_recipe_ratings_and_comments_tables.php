<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_ratings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')
                ->constrained('recipes')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->smallInteger('rating');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(['recipe_id', 'user_id'], 'recipe_ratings_recipe_user_unique');
            $table->index('user_id', 'recipe_ratings_user_id_index');
        });

        DB::statement('
            ALTER TABLE recipe_ratings
            ADD CONSTRAINT recipe_ratings_rating_range_check
            CHECK (rating BETWEEN 1 AND 5)
        ');

        Schema::create('recipe_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')
                ->constrained('recipes')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();
            $table->text('content');
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->index(['recipe_id', 'created_at'], 'recipe_comments_recipe_created_at_index');
            $table->index('user_id', 'recipe_comments_user_id_index');
        });

        DB::statement("
            ALTER TABLE recipe_comments
            ADD CONSTRAINT recipe_comments_content_not_blank_check
            CHECK (content ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_comments');
        Schema::dropIfExists('recipe_ratings');
    }
};
