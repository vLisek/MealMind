<?php

namespace App\Http\Resources;

use App\Models\RecipeIngredient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RecipeIngredient
 */
class RecipeIngredientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'position' => $this->position,
            'ingredient_id' => $this->ingredient_id,
            'ingredient' => $this->ingredient === null ? null : [
                'id' => $this->ingredient->id,
                'name' => $this->ingredient->name,
                'is_active' => $this->ingredient->is_active,
            ],
            'unit_id' => $this->unit_id,
            'unit' => $this->unit === null ? null : [
                'id' => $this->unit->id,
                'code' => $this->unit->code,
                'name' => $this->unit->name,
                'symbol' => $this->unit->symbol,
                'dimension' => $this->unit->dimension->value,
                'is_base' => $this->unit->is_base,
                'is_active' => $this->unit->is_active,
            ],
            'quantity' => $this->quantity,
            'normalized_quantity' => $this->normalized_quantity,
            'normalized_unit' => $this->normalizedUnit === null ? null : [
                'id' => $this->normalizedUnit->id,
                'code' => $this->normalizedUnit->code,
                'name' => $this->normalizedUnit->name,
                'symbol' => $this->normalizedUnit->symbol,
                'dimension' => $this->normalizedUnit->dimension->value,
            ],
            'is_normalized' => $this->normalized_quantity !== null && $this->normalized_unit_id !== null,
            'source_ingredient_name' => $this->source_ingredient_name,
            'source_quantity_text' => $this->source_quantity_text,
            'notes' => $this->notes,
        ];
    }
}
