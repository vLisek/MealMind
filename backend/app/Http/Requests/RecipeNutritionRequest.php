<?php

namespace App\Http\Requests;

use App\Services\Recipes\RecipeNutritionReader;
use App\Services\Recipes\RecipeNutritionSnapshot;
use Illuminate\Support\Facades\Gate;

class RecipeNutritionRequest extends RecipeServingsRequest
{
    private RecipeNutritionSnapshot $snapshot;

    public function authorize(): bool
    {
        $this->snapshot = app(RecipeNutritionReader::class)->read((int) $this->route('recipe'));
        Gate::forUser($this->user())->authorize('view', $this->snapshot->recipe);

        return true;
    }

    public function snapshot(): RecipeNutritionSnapshot
    {
        return $this->snapshot;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        array_unshift($rules['servings'], 'sometimes');

        return $rules;
    }

    public function targetServings(): ?int
    {
        $servings = $this->validated('servings');

        return $servings === null ? null : (int) $servings;
    }
}
