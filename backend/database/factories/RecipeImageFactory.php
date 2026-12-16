<?php

namespace Database\Factories;

use App\Models\Recipe;
use App\Models\RecipeImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<RecipeImage>
 */
class RecipeImageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'recipe_id' => Recipe::factory(),
            'disk' => 'local',
            'path' => 'recipes/'.Str::uuid().'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => fake()->numberBetween(20000, 500000),
            'width' => 1200,
            'height' => 800,
            'source_url' => null,
            'license' => null,
            'attribution' => null,
        ];
    }

    public function withAttribution(): static
    {
        return $this->state(fn (): array => [
            'source_url' => 'https://example.test/images/recipe.jpg',
            'license' => 'CC-BY-4.0',
            'attribution' => 'Synthetic Test Dataset',
        ]);
    }
}
