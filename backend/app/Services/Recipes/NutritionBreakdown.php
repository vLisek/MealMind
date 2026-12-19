<?php

namespace App\Services\Recipes;

use App\Enums\RecipeNutritionStatus;
use Brick\Math\BigRational;

final readonly class NutritionBreakdown
{
    /**
     * @param  array<string, array{value: BigRational|null, status: RecipeNutritionStatus}>  $nutrients
     */
    public function __construct(
        public RecipeNutritionStatus $status,
        public array $nutrients,
    ) {}
}
