<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IngredientUnitConversion>
 */
class IngredientUnitConversionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingredient_id' => Ingredient::factory(),
            'unit_id' => Unit::factory()->countDimension()->withoutConversionFactor(),
            'grams_per_unit' => '55.000000',
            'milliliters_per_unit' => null,
            'source' => 'synthetic_test_data',
        ];
    }

    public function gramsOnly(string $grams = '55.000000'): static
    {
        return $this->state(fn (): array => [
            'grams_per_unit' => $grams,
            'milliliters_per_unit' => null,
        ]);
    }

    public function millilitersOnly(string $milliliters = '250.000000'): static
    {
        return $this->state(fn (): array => [
            'grams_per_unit' => null,
            'milliliters_per_unit' => $milliliters,
        ]);
    }
}
