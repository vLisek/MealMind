<?php

namespace App\Services\Recipes;

use App\Enums\ScalingFailure;
use Brick\Math\BigRational;

/**
 * When `failure` is set the recipe could not be scaled: there is no factor and
 * the ingredient list is empty.
 */
final readonly class ScaledRecipe
{
    /**
     * @param  list<ScaledIngredient>  $ingredients  in recipe order
     */
    public function __construct(
        public ?int $baseServings,
        public int $targetServings,
        public ?BigRational $factor,
        public array $ingredients,
        public ?ScalingFailure $failure = null,
    ) {}
}
