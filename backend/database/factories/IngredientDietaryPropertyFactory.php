<?php

namespace Database\Factories;

use App\Enums\DietaryPropertyStatus;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IngredientDietaryProperty>
 */
class IngredientDietaryPropertyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ingredient_id' => Ingredient::factory(),
            'dietary_property_id' => DietaryProperty::factory(),
            'status' => DietaryPropertyStatus::Unknown,
            'source' => 'manual',
            'notes' => null,
        ];
    }

    public function present(): static
    {
        return $this->state(fn (): array => [
            'status' => DietaryPropertyStatus::Present,
        ]);
    }

    public function absent(): static
    {
        return $this->state(fn (): array => [
            'status' => DietaryPropertyStatus::Absent,
        ]);
    }

    public function unknown(): static
    {
        return $this->state(fn (): array => [
            'status' => DietaryPropertyStatus::Unknown,
        ]);
    }
}
