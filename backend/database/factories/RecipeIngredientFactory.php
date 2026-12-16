<?php

namespace Database\Factories;

use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecipeIngredient>
 */
class RecipeIngredientFactory extends Factory
{
    private static int $positionSequence = 1;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'recipe_id' => Recipe::factory(),
            'ingredient_id' => Ingredient::factory(),
            'unit_id' => Unit::factory(),
            'quantity' => '100.000000',
            'normalized_quantity' => null,
            'normalized_unit_id' => null,
            'source_ingredient_name' => null,
            'source_quantity_text' => null,
            'notes' => null,
            'position' => self::$positionSequence++,
        ];
    }

    public function descriptive(string $name = 'Domowa mieszanka przypraw'): static
    {
        return $this->state(fn (): array => [
            'ingredient_id' => null,
            'source_ingredient_name' => $name,
        ]);
    }

    public function unparsed(string $name = 'Mixed herbs', string $quantityText = 'To taste'): static
    {
        return $this->state(fn (): array => [
            'ingredient_id' => null,
            'unit_id' => null,
            'quantity' => null,
            'normalized_quantity' => null,
            'normalized_unit_id' => null,
            'source_ingredient_name' => $name,
            'source_quantity_text' => $quantityText,
        ]);
    }

    public function normalized(?Unit $unit = null, string $quantity = '100.000000'): static
    {
        return $this->state(fn (): array => [
            'normalized_quantity' => $quantity,
            'normalized_unit_id' => $unit?->id ?? Unit::factory(),
        ]);
    }
}
