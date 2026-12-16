<?php

namespace Database\Factories;

use App\Enums\DietaryPropertyType;
use App\Models\DietaryProperty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DietaryProperty>
 */
class DietaryPropertyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'prop_'.fake()->unique()->bothify('????####');

        return [
            'type' => DietaryPropertyType::Allergen,
            'code' => $code,
            'name' => ucfirst(str_replace('_', ' ', $code)),
            'description' => fake()->optional()->sentence(),
        ];
    }

    public function diet(): static
    {
        return $this->state(fn (): array => [
            'type' => DietaryPropertyType::Diet,
        ]);
    }

    public function allergen(): static
    {
        return $this->state(fn (): array => [
            'type' => DietaryPropertyType::Allergen,
        ]);
    }

    public function intolerance(): static
    {
        return $this->state(fn (): array => [
            'type' => DietaryPropertyType::Intolerance,
        ]);
    }

    public function restriction(): static
    {
        return $this->state(fn (): array => [
            'type' => DietaryPropertyType::Restriction,
        ]);
    }
}
