<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipe_tag', function (Blueprint $table): void {
            $table->foreignId('recipe_id')
                ->constrained('recipes')
                ->cascadeOnDelete();
            $table->foreignId('recipe_tag_id')
                ->constrained('recipe_tags')
                ->cascadeOnDelete();

            $table->primary(['recipe_id', 'recipe_tag_id']);
            $table->index('recipe_tag_id', 'recipe_tag_recipe_tag_id_index');
        });

        Schema::create('recipe_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')
                ->unique('recipe_images_recipe_id_unique')
                ->constrained('recipes')
                ->cascadeOnDelete();
            $table->string('disk', 64);
            $table->string('path', 512);
            $table->string('mime_type', 100);
            $table->bigInteger('size_bytes');
            $table->integer('width');
            $table->integer('height');
            $table->text('source_url')->nullable();
            $table->string('license', 255)->nullable();
            $table->text('attribution')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(['disk', 'path'], 'recipe_images_disk_path_unique');
        });

        DB::statement("
            ALTER TABLE recipe_images
            ADD CONSTRAINT recipe_images_disk_not_blank_check
            CHECK (disk ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE recipe_images
            ADD CONSTRAINT recipe_images_path_not_blank_check
            CHECK (path ~ '[^[:space:]]')
        ");

        DB::statement("
            ALTER TABLE recipe_images
            ADD CONSTRAINT recipe_images_mime_type_not_blank_check
            CHECK (mime_type ~ '[^[:space:]]')
        ");

        DB::statement('
            ALTER TABLE recipe_images
            ADD CONSTRAINT recipe_images_size_bytes_positive_check
            CHECK (size_bytes > 0)
        ');

        DB::statement('
            ALTER TABLE recipe_images
            ADD CONSTRAINT recipe_images_width_positive_check
            CHECK (width > 0)
        ');

        DB::statement('
            ALTER TABLE recipe_images
            ADD CONSTRAINT recipe_images_height_positive_check
            CHECK (height > 0)
        ');

        DB::statement("
            ALTER TABLE recipe_images
            ADD CONSTRAINT recipe_images_source_url_not_blank_check
            CHECK (source_url IS NULL OR source_url ~ '[^[:space:]]')
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_images');
        Schema::dropIfExists('recipe_tag');
    }
};
