<?php

namespace App\Services\Units;

use App\Enums\UnitDimension;
use App\Exceptions\Units\InvalidUnitConversionDefinition;
use App\Models\Unit;

/**
 * Product data may define what a unit has no standard for, never replace a
 * standard factor: no grams for a standard mass unit, no millilitres for a
 * standard volume unit.
 */
final class UnitConversionRules
{
    public static function overridesStandard(Unit $unit, UnitDimension $axis): bool
    {
        return $unit->dimension === $axis && $unit->conversion_factor !== null;
    }

    /**
     * @throws InvalidUnitConversionDefinition
     */
    public static function assertValid(Unit $unit, ?string $gramsPerUnit, ?string $millilitersPerUnit): void
    {
        if ($gramsPerUnit !== null && self::overridesStandard($unit, UnitDimension::Mass)) {
            throw new InvalidUnitConversionDefinition('grams_per_unit', $unit->code);
        }

        if ($millilitersPerUnit !== null && self::overridesStandard($unit, UnitDimension::Volume)) {
            throw new InvalidUnitConversionDefinition('milliliters_per_unit', $unit->code);
        }
    }
}
