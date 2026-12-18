<?php

namespace App\Http\Resources;

use App\Models\Recipe;
use App\Models\RecipeTag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cookbook list item. Requires `category`, `tags`, `image` and counts of
 * `ingredients` and `steps`.
 *
 * @mixin Recipe
 */
class RecipeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'owner_type' => $this->owner_type->value,
            'title' => $this->title,
            'description' => $this->description,
            'preparation_time_minutes' => $this->preparation_time_minutes,
            'servings' => $this->servings,
            'visibility' => $this->visibility->value,
            'source' => $this->source->value,
            'category' => $this->category === null
                ? null
                : (new RecipeCategoryResource($this->category))->resolve($request),
            'tags' => $this->tags
                ->sortBy(static fn (RecipeTag $tag): string => mb_strtolower($tag->name).'#'.$tag->id)
                ->map(static fn (RecipeTag $tag): array => (new RecipeTagResource($tag))->resolve($request))
                ->values()
                ->all(),
            'image' => $this->image === null
                ? null
                : (new RecipeImageResource($this->image))->resolve($request),
            'ingredients_count' => $this->ingredients_count ?? $this->ingredients->count(),
            'steps_count' => $this->steps_count ?? $this->steps->count(),
            'created_at' => $this->created_at?->utc()->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->utc()->toIso8601ZuluString(),
        ];
    }
}
