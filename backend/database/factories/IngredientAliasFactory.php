<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\IngredientAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IngredientAlias>
 */
class IngredientAliasFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true));

        return [
            'ingredient_id' => Ingredient::factory(),
            'name' => $name,
            'normalized_name' => mb_strtolower($name),
            'locale' => fake()->randomElement(['pl', 'en', null]),
        ];
    }
}
