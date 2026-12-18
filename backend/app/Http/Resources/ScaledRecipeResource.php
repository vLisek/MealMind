<?php

namespace App\Http\Resources;

use App\Services\Recipes\ScaledIngredient;
use App\Services\Recipes\ScaledRecipe;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Serializes a read-only `ScaledRecipe` computed by `RecipeScaler` (#46).
 */
class ScaledRecipeResource extends JsonResource
{
    public function __construct(
        private readonly int $recipeId,
        private readonly ScaledRecipe $scaled,
    ) {
        parent::__construct($scaled);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'recipe_id' => $this->recipeId,
            'base_servings' => $this->scaled->baseServings,
            'target_servings' => $this->scaled->targetServings,
            'factor' => $this->scaled->factor === null
                ? null
                : (string) $this->scaled->factor->toScale(6, RoundingMode::HalfUp),
            'failure' => $this->scaled->failure?->value,
            'ingredients' => array_map(
                static fn (ScaledIngredient $item): array => [
                    'id' => $item->source->id,
                    'position' => $item->source->position,
                    'ingredient_id' => $item->source->ingredient_id,
                    'ingredient' => $item->source->ingredient === null ? null : [
                        'id' => $item->source->ingredient->id,
                        'name' => $item->source->ingredient->name,
                        'is_active' => $item->source->ingredient->is_active,
                    ],
                    'unit_id' => $item->source->unit_id,
                    'unit' => $item->source->unit === null ? null : [
                        'id' => $item->source->unit->id,
                        'code' => $item->source->unit->code,
                        'name' => $item->source->unit->name,
                        'symbol' => $item->source->unit->symbol,
                        'dimension' => $item->source->unit->dimension->value,
                    ],
                    'source_quantity' => $item->source->quantity,
                    'scaled_quantity' => $item->quantity,
                    'source_ingredient_name' => $item->source->source_ingredient_name,
                    'source_quantity_text' => $item->source->source_quantity_text,
                    'notes' => $item->source->notes,
                    'failure' => $item->failure?->value,
                ],
                $this->scaled->ingredients,
            ),
        ];
    }
}
