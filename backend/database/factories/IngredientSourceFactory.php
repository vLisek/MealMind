<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\IngredientSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IngredientSource>
 */
class IngredientSourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingredient_id' => Ingredient::factory(),
            'source' => 'usda_fdc',
            'external_id' => (string) fake()->unique()->numberBetween(100000, 9999999),
            'source_name' => fake()->words(3, true),
            'source_version' => '2026-test',
            'source_updated_at' => now()->subDays(5),
            'imported_at' => now(),
        ];
    }
}
