<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const JSON_COLLECTIONS = [
        'allergies',
        'intolerances',
        'food_preferences',
        'food_restrictions',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('diet_type', 64)->nullable();

            foreach (self::JSON_COLLECTIONS as $column) {
                $table->jsonb($column)->default('[]');
            }

            $table->string('nutrition_goal', 64)->nullable();
            $table->integer('daily_calorie_target')->nullable();
            $table->decimal('protein_target_g', 8, 2)->nullable();
            $table->decimal('carbohydrate_target_g', 8, 2)->nullable();
            $table->decimal('fat_target_g', 8, 2)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });

        foreach (self::JSON_COLLECTIONS as $column) {
            DB::statement(
                "ALTER TABLE user_profiles ADD CONSTRAINT user_profiles_{$column}_array_check CHECK (jsonb_typeof({$column}) = 'array')"
            );
        }

        DB::statement('ALTER TABLE user_profiles ADD CONSTRAINT user_profiles_daily_calorie_target_check CHECK (daily_calorie_target > 0)');
        DB::statement('ALTER TABLE user_profiles ADD CONSTRAINT user_profiles_protein_target_g_check CHECK (protein_target_g >= 0)');
        DB::statement('ALTER TABLE user_profiles ADD CONSTRAINT user_profiles_carbohydrate_target_g_check CHECK (carbohydrate_target_g >= 0)');
        DB::statement('ALTER TABLE user_profiles ADD CONSTRAINT user_profiles_fat_target_g_check CHECK (fat_target_g >= 0)');

        // Istniejący użytkownicy otrzymują puste profile. Operacja jest
        // idempotentna i nie nadpisuje już istniejących profili.
        DB::statement(
            'INSERT INTO user_profiles (user_id, created_at, updated_at)
             SELECT id, now(), now() FROM users
             ON CONFLICT (user_id) DO NOTHING'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_profiles');
    }
};
