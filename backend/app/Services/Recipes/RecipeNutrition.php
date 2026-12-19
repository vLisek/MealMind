<?php

namespace App\Services\Recipes;

use App\Enums\RecipeNutritionStatus;

final readonly class RecipeNutrition
{
    /**
     * @param  list<array{code: string, recipe_ingredient_id: int|null, nutrients: list<string>, scopes: list<string>}>  $issues
     */
    public function __construct(
        public int $recipeId,
        public ?int $baseServings,
        public ?int $targetServings,
        public NutritionBreakdown $total,
        public NutritionBreakdown $perServing,
        public NutritionBreakdown $forTargetServings,
        public array $issues,
    ) {}

    public function status(): RecipeNutritionStatus
    {
        return match (true) {
            $this->total->status === RecipeNutritionStatus::Unavailable => RecipeNutritionStatus::Unavailable,
            $this->total->status === RecipeNutritionStatus::Complete
                && $this->perServing->status === RecipeNutritionStatus::Complete
                && $this->forTargetServings->status === RecipeNutritionStatus::Complete => RecipeNutritionStatus::Complete,
            default => RecipeNutritionStatus::Partial,
        };
    }
}
