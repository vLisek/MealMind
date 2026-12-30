<?php

namespace App\Http\Requests;

use App\Models\Recipe;
use App\Services\Recipes\ReadSnapshot;
use Illuminate\Support\Facades\Gate;

/**
 * Query parameters of `GET /api/recipes/{recipe}/scaled?servings={N}`.
 * Authorizes and loads the recipe and its ingredients from one MVCC snapshot.
 */
class ScaleRecipeRequest extends RecipeServingsRequest
{
    private Recipe $recipe;

    public function authorize(): bool
    {
        $recipeId = (int) $this->route('recipe');

        $this->recipe = app(ReadSnapshot::class)->run(function () use ($recipeId): Recipe {
            $recipe = Recipe::query()->findOrFail($recipeId);
            Gate::forUser($this->user())->authorize('view', $recipe);
            $recipe->load(['ingredients.ingredient', 'ingredients.unit']);

            return $recipe;
        });

        return true;
    }

    public function recipe(): Recipe
    {
        return $this->recipe;
    }

    public function targetServings(): int
    {
        return (int) $this->validated('servings');
    }
}
