<?php

namespace App\Http\Resources;

use App\Services\Dietary\DietaryClassificationReason;
use App\Services\Dietary\DietaryPropertyClassification;
use App\Services\Dietary\RecipeCompatibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeDietaryResource extends JsonResource
{
    /** @param array<string, DietaryPropertyClassification>|RecipeCompatibility $result */
    public function __construct(
        private readonly int $recipeId,
        private readonly array|RecipeCompatibility $result,
    ) {
        parent::__construct($result);
    }

    public function toArray(Request $request): array
    {
        if (is_array($this->result)) {
            return [
                'recipe_id' => $this->recipeId,
                'properties' => array_values(array_map($this->property(...), $this->result)),
            ];
        }

        return [
            'recipe_id' => $this->recipeId,
            'status' => $this->result->status->value,
            'requirements' => array_map(fn (array $requirement): array => [
                'field' => $requirement['field'],
                'value' => $requirement['value'],
                'status' => $requirement['status']->value,
                'reason' => $requirement['reason'],
                'classification' => $requirement['classification'] === null ? null : $this->property($requirement['classification']),
                'product_id' => $requirement['productId'],
                'recipe_ingredient_ids' => $requirement['recipeIngredientIds'],
            ], $this->result->requirements),
            'preferences' => $this->result->preferences,
        ];
    }

    private function property(DietaryPropertyClassification $property): array
    {
        return [
            'type' => $property->type->value,
            'code' => $property->code,
            'status' => $property->status->value,
            'incomplete' => array_any($property->reasons, static fn (DietaryClassificationReason $reason): bool => in_array(
                $reason->kind, ['missing_assessment', 'missing_ingredient', 'missing_source', 'unknown_assessment', 'no_ingredients'], true,
            )),
            'has_conflict' => array_any($property->reasons, static fn (DietaryClassificationReason $reason): bool => $reason->kind === 'conflicting_diet_evidence'),
            'decisive_recipe_ingredient_ids' => $property->decisiveRecipeIngredientIds,
            'reasons' => array_map(static fn (DietaryClassificationReason $reason): array => [
                'kind' => $reason->kind,
                'status' => $reason->status->value,
                'property_code' => $reason->propertyCode,
                'source' => $reason->source,
                'recipe_ingredient_id' => $reason->recipeIngredientId,
            ], $property->reasons),
        ];
    }
}
