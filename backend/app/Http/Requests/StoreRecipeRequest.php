<?php

namespace App\Http\Requests;

use App\Models\Recipe;
use Illuminate\Support\Facades\Gate;

class StoreRecipeRequest extends RecipePayloadRequest
{
    public function authorize(): bool
    {
        Gate::authorize('create', Recipe::class);

        return true;
    }

    protected function isCreate(): bool
    {
        return true;
    }
}
