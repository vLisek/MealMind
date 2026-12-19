<?php

namespace App\Http\Requests;

/**
 * Query parameters of `GET /api/recipes/{recipe}/scaled?servings={N}`.
 */
class ScaleRecipeRequest extends RecipeServingsRequest
{
    public function targetServings(): int
    {
        return (int) $this->validated('servings');
    }
}
