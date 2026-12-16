<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use App\Models\IngredientSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IngredientNutrition>
 */
class IngredientNutritionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingredient_id' => Ingredient::factory(),
            'energy_kcal' => '150.0000',
            'protein_g' => '10.5000',
            'carbohydrates_g' => '18.2500',
            'fat_g' => '3.7500',
            'source' => 'manual',
            'ingredient_source_id' => null,
        ];
    }

    public function manual(): static
    {
        return $this->state(fn (): array => [
            'source' => 'manual',
            'ingredient_source_id' => null,
        ]);
    }

    public function fromSource(IngredientSource $ingredientSource): static
    {
        return $this->state(fn (): array => [
            'ingredient_id' => $ingredientSource->ingredient_id,
            'source' => $ingredientSource->source,
            'ingredient_source_id' => $ingredientSource->id,
        ]);
    }

    public function incomplete(): static
    {
        return $this->state(fn (): array => [
            'energy_kcal' => '45.0000',
            'protein_g' => null,
            'carbohydrates_g' => null,
            'fat_g' => null,
        ]);
    }

    public function zeroValues(): static
    {
        return $this->state(fn (): array => [
            'energy_kcal' => '0.0000',
            'protein_g' => '0.0000',
            'carbohydrates_g' => '0.0000',
            'fat_g' => '0.0000',
        ]);
    }
}
