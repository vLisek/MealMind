<?php

namespace App\Http\Requests;

use App\Models\Ingredient;
use App\Services\Ingredients\IngredientSearch;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Query parameters of `GET /api/admin/ingredients`: the public ones plus
 * `is_active` and `source`.
 */
class AdminIndexIngredientsRequest extends IndexIngredientsRequest
{
    public function authorize(): bool
    {
        Gate::authorize('viewAnyAsAdmin', Ingredient::class);

        return true;
    }

    public function rules(): array
    {
        return parent::rules() + [
            'is_active' => ['nullable', 'string', Rule::in(['true', 'false', '1', '0'])],
            'source' => ['nullable', 'string', Rule::in(IngredientSearch::ORIGINS)],
        ];
    }
}
