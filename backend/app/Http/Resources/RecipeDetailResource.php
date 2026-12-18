<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class RecipeDetailResource extends RecipeResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'ingredients' => RecipeIngredientResource::collection($this->ingredients)->resolve($request),
            'steps' => RecipeStepResource::collection($this->steps)->resolve($request),
        ];
    }
}
