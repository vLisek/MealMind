<?php

namespace App\Services\Recipes;

use App\Enums\ScalingFailure;
use App\Models\RecipeIngredient;
use Brick\Math\BigRational;

/**
 * One recipe ingredient for another number of servings. The unit and product are
 * those of `source`, which is not modified.
 */
final readonly class ScaledIngredient
{
    public function __construct(
        public RecipeIngredient $source,
        /** Unrounded value, for further arithmetic such as unit conversion. */
        public ?BigRational $exact,
        /** `exact` rounded half up to 6 decimal places. */
        public ?string $quantity,
        public ?ScalingFailure $failure,
    ) {}
}
