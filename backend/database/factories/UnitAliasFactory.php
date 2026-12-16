<?php

namespace Database\Factories;

use App\Models\Unit;
use App\Models\UnitAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitAlias>
 */
class UnitAliasFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $alias = fake()->unique()->bothify('alias_????##');

        return [
            'unit_id' => Unit::factory(),
            'alias' => $alias,
            'normalized_alias' => mb_strtolower($alias),
            'locale' => fake()->randomElement(['pl', 'en', null]),
        ];
    }
}
