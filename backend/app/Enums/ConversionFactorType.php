<?php

namespace App\Enums;

enum ConversionFactorType: string
{
    case UnitStandard = 'unit_standard';
    case ProductGramsPerUnit = 'product_grams_per_unit';
    case ProductMillilitersPerUnit = 'product_milliliters_per_unit';
    case ProductDensity = 'product_density';
}
