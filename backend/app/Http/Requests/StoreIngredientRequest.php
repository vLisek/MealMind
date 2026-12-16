<?php

namespace App\Http\Requests;

use App\Models\Ingredient;
use Illuminate\Support\Facades\Gate;

class StoreIngredientRequest extends IngredientPayloadRequest
{
    /** Checked here, so a forbidden request gets 403 before any validation. */
    public function authorize(): bool
    {
        Gate::authorize('create', Ingredient::class);

        return true;
    }

    protected function requiresName(): bool
    {
        return true;
    }
}
