<?php

namespace App\Services\Units;

use App\Enums\UnitDimension;
use App\Models\Unit;
use RuntimeException;

/**
 * The base unit of a dimension. Its absence is a broken installation, not a
 * missing resource, so it must not surface as 404.
 */
final class BaseUnits
{
    public static function of(UnitDimension $dimension): Unit
    {
        return Unit::query()
            ->where('dimension', $dimension->value)
            ->where('is_base', true)
            ->first()
            ?? throw new RuntimeException("No base unit for [{$dimension->value}]: run UnitSeeder.");
    }
}
