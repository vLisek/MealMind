<?php

namespace App\Services\Dietary;

use App\Enums\DietaryPropertyStatus as Status;
use App\Enums\DietaryPropertyType as Type;
use App\Models\DietaryProperty;
use App\Models\IngredientDietaryProperty;
use App\Models\RecipeIngredient;

final class RecipeDietaryClassifier
{
    public function __construct(private readonly IngredientDietaryClassifier $products) {}

    /**
     * @param  iterable<DietaryProperty>  $properties
     * @param  iterable<RecipeIngredient>  $ingredients
     * @param  array<int, iterable<IngredientDietaryProperty>>  $assignmentsByProduct  Preloaded by catalog ingredient ID.
     * @return array<string, DietaryPropertyClassification> Results keyed by type and code.
     */
    public function classify(iterable $properties, iterable $ingredients, array $assignmentsByProduct): array
    {
        $dictionary = [];
        foreach ($properties as $property) {
            $dictionary[] = $property;
        }
        $positions = [];
        foreach ($ingredients as $position) {
            $positions[$position->id] = $position->ingredient_id;
        }
        ksort($positions, SORT_NUMERIC);

        $unknown = $this->products->classify($dictionary, []);
        $byProduct = [];
        $statuses = [];
        $reasons = [];
        foreach ($positions as $positionId => $productId) {
            $productResults = $unknown;
            if ($productId !== null) {
                $productResults = $byProduct[$productId] ??= $this->products->classify($dictionary, $assignmentsByProduct[$productId] ?? []);
            }
            foreach ($productResults as $key => $result) {
                $statuses[$key][$result->status->value][] = $positionId;
                if ($productId === null) {
                    $reasons[$key][] = new DietaryClassificationReason('missing_ingredient', Status::Unknown, $result->code, recipeIngredientId: $positionId);

                    continue;
                }
                foreach ($result->reasons as $reason) {
                    $reasons[$key][] = $reason->atRecipeIngredient($positionId);
                }
            }
        }

        $classifications = [];
        foreach ($unknown as $key => $property) {
            $byStatus = $statuses[$key] ?? [];
            $status = $this->aggregate($property->type, $byStatus);
            $classifications[$key] = new DietaryPropertyClassification(
                $property->type,
                $property->code,
                $status,
                $reasons[$key] ?? [new DietaryClassificationReason('no_ingredients', Status::Unknown, $property->code)],
                $byStatus[$status->value] ?? [],
            );
        }

        return $classifications;
    }

    /** @param array<string, list<int>> $byStatus */
    private function aggregate(Type $type, array $byStatus): Status
    {
        $priority = match ($type) {
            Type::Diet => [Status::Absent, Status::Unknown, Status::Present],
            Type::Allergen, Type::Intolerance => [Status::Present, Status::MayContain, Status::Unknown, Status::Absent],
            Type::Restriction => [Status::Present, Status::Unknown, Status::Absent],
        };
        foreach ($priority as $status) {
            if (isset($byStatus[$status->value])) {
                return $status;
            }
        }

        return Status::Unknown;
    }
}
