<?php

namespace App\Enums;

enum ScalingFailure: string
{
    /** The recipe has no base number of servings. */
    case MissingServings = 'missing_servings';
    case MissingQuantity = 'missing_quantity';
    /** The scaled quantity rounds to 0 or exceeds NUMERIC(14,6). */
    case ResultOutOfRange = 'result_out_of_range';
}
