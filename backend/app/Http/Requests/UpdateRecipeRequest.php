<?php

namespace App\Http\Requests;

use App\Models\Recipe;
use Illuminate\Support\Facades\Gate;

class UpdateRecipeRequest extends RecipePayloadRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('recipe'));

        return true;
    }

    protected function isCreate(): bool
    {
        return false;
    }

    protected function existingRecipe(): ?Recipe
    {
        $recipe = $this->route('recipe');

        return $recipe instanceof Recipe ? $recipe : null;
    }
}
