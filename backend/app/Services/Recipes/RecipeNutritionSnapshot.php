<?php

namespace App\Services\Recipes;

use App\Models\Recipe;
use App\Models\Unit;

final readonly class RecipeNutritionSnapshot
{
    public function __construct(
        public Recipe $recipe,
        public ?Unit $gram,
    ) {}
}
