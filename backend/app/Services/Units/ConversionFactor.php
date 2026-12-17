<?php

namespace App\Services\Units;

use App\Enums\ConversionFactorType;

/**
 * One number a conversion relied on. `unitCode` is null for density; `source`
 * is the provenance of a product conversion, when recorded.
 */
final readonly class ConversionFactor
{
    public function __construct(
        public ConversionFactorType $type,
        public string $value,
        public ?string $unitCode = null,
        public ?string $source = null,
    ) {}
}
