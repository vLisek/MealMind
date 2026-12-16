<?php

namespace App\Http\Requests;

use Illuminate\Support\Facades\Gate;

class UpdateIngredientRequest extends IngredientPayloadRequest
{
    public function authorize(): bool
    {
        Gate::authorize('update', $this->route('ingredient'));

        return true;
    }

    protected function requiresName(): bool
    {
        return false;
    }
}
