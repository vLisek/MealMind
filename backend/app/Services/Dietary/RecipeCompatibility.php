<?php

namespace App\Services\Dietary;

use App\Enums\RecipeCompatibilityStatus;

final readonly class RecipeCompatibility
{
    /**
     * @param  list<array{field: string, value: string, status: RecipeCompatibilityStatus, reason: string, classification: ?DietaryPropertyClassification, productId: ?int, recipeIngredientIds: list<int>}>  $requirements
     * @param  list<array{field: string, value: string, fulfilled: ?bool}>  $preferences
     */
    public function __construct(
        public RecipeCompatibilityStatus $status,
        public array $requirements,
        public array $preferences,
    ) {}
}
