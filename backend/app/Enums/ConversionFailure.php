<?php

namespace App\Enums;

/**
 * Why a well-formed request has no result. Missing data is never reported as 0.
 */
enum ConversionFailure: string
{
    case MissingQuantity = 'missing_quantity';
    case MissingUnit = 'missing_unit';
    /** The units belong to different dimensions and no product was given. */
    case IncompatibleUnits = 'incompatible_units';
    /** A unit has no standard size, so a product is needed to define it. */
    case MissingIngredient = 'missing_ingredient';
    case MissingDensity = 'missing_density';
    case MissingUnitConversion = 'missing_unit_conversion';
    /** A non-zero result that rounds to 0 or exceeds NUMERIC(14,6). */
    case ResultOutOfRange = 'result_out_of_range';
}
