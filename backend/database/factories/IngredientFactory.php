<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ingredient>
 */
class IngredientFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true));

        return [
            'name' => $name,
            'normalized_name' => mb_strtolower($name),
            'description' => fake()->optional()->sentence(),
            'density_g_per_ml' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    public function withDensity(string $density = '0.920000'): static
    {
        return $this->state(fn (): array => [
            'density_g_per_ml' => $density,
        ]);
    }

    public function withoutNutrition(): static
    {
        return $this;
    }

    public function withNutrition(array $attributes = []): static
    {
        return $this->afterCreating(function (Ingredient $ingredient) use ($attributes): void {
            IngredientNutrition::factory()
                ->for($ingredient)
                ->create($attributes);
        });
    }
}
