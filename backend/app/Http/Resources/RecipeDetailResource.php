<?php

namespace App\Http\Resources;

use App\Enums\RecipeOwnerType;
use Illuminate\Http\Request;

class RecipeDetailResource extends RecipeResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();
        $isOwner = $viewer !== null
            && $this->owner_type === RecipeOwnerType::User
            && $this->user_id === $viewer->id;

        return parent::toArray($request) + [
            'is_owner' => $isOwner,
            'ingredients' => RecipeIngredientResource::collection($this->ingredients)->resolve($request),
            'steps' => RecipeStepResource::collection($this->steps)->resolve($request),
            'provenance' => RecipeProvenance::of($this->resource),
            'missing' => RecipeProvenance::missing($this->resource),
        ];
    }
}
