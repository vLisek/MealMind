<?php

namespace App\Http\Resources;

use App\Enums\NutrientField;
use App\Enums\NutritionStatus;
use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Services\Ingredients\IngredientSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Catalog list item. Requires the `aliases`, `nutrition` and `sources`
 * relations; decimal values are strings or null.
 *
 * @mixin Ingredient
 */
class IngredientResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'aliases' => $this->aliases
                ->sortBy('id')
                ->map(fn (IngredientAlias $alias): array => ['name' => $alias->name, 'locale' => $alias->locale])
                ->values()
                ->all(),
            'is_active' => $this->is_active,
            // Where the product comes from and where its values come from differ
            // after an administrator edits imported nutrition.
            'origin' => $this->sources->sortBy('id')->first()?->source ?? IngredientSearch::ORIGIN_MANUAL,
            'nutrition_source' => $this->nutrition?->source,
            'nutrition' => $this->nutritionValues(),
            'nutrition_status' => NutritionStatus::fromNutrition($this->nutrition)->value,
        ];
    }

    /**
     * @return array<string, string|null>|null null when there is no record at all
     */
    private function nutritionValues(): ?array
    {
        if ($this->nutrition === null) {
            return null;
        }

        $values = [];

        foreach (NutrientField::values() as $column) {
            $values[$column] = $this->nutrition->getAttribute($column);
        }

        return $values;
    }
}
