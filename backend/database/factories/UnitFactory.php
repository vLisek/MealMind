<?php

namespace Database\Factories;

use App\Enums\UnitDimension;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'unit_'.fake()->unique()->bothify('????####');

        return [
            'code' => $code,
            'name' => ucfirst($code),
            'symbol' => substr($code, -6),
            'dimension' => UnitDimension::Mass,
            'conversion_factor' => '10.000000000',
            'is_base' => false,
            'is_active' => true,
        ];
    }

    public function base(UnitDimension $dimension = UnitDimension::Mass): static
    {
        $defaults = match ($dimension) {
            UnitDimension::Mass => ['code' => 'g', 'name' => 'Gram', 'symbol' => 'g'],
            UnitDimension::Volume => ['code' => 'ml', 'name' => 'Mililitr', 'symbol' => 'ml'],
            UnitDimension::Count => ['code' => 'piece', 'name' => 'Sztuka', 'symbol' => 'szt.'],
        };

        return $this->state(fn (): array => [
            'code' => $defaults['code'],
            'name' => $defaults['name'],
            'symbol' => $defaults['symbol'],
            'dimension' => $dimension,
            'conversion_factor' => '1.000000000',
            'is_base' => true,
        ]);
    }

    public function mass(): static
    {
        return $this->state(fn (): array => [
            'dimension' => UnitDimension::Mass,
        ]);
    }

    public function volume(): static
    {
        return $this->state(fn (): array => [
            'dimension' => UnitDimension::Volume,
        ]);
    }

    public function countDimension(): static
    {
        return $this->state(fn (): array => [
            'dimension' => UnitDimension::Count,
        ]);
    }

    public function withoutConversionFactor(): static
    {
        return $this->state(fn (): array => [
            'is_base' => false,
            'conversion_factor' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
