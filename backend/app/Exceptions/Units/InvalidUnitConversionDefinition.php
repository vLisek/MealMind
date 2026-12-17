<?php

namespace App\Exceptions\Units;

use InvalidArgumentException;

/**
 * A product conversion that would override a unit's standard factor.
 */
class InvalidUnitConversionDefinition extends InvalidArgumentException
{
    public function __construct(
        public readonly string $field,
        public readonly string $unitCode,
    ) {
        parent::__construct(
            "[{$field}] cannot be set for unit [{$unitCode}]: it already has a standard factor in that dimension."
        );
    }
}
