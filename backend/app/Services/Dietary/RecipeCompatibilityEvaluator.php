<?php

namespace App\Services\Dietary;

use App\Enums\DietaryPropertyStatus as PropertyStatus;
use App\Enums\DietType;
use App\Enums\RecipeCompatibilityStatus as Compatibility;
use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Models\RecipeIngredient;
use App\Models\UserProfile;
use App\Services\Ingredients\IngredientNameNormalizer;

final class RecipeCompatibilityEvaluator
{
    public function __construct(private readonly IngredientNameNormalizer $names) {}

    /**
     * @param  iterable<DietaryProperty>  $dictionary
     * @param  array<string, DietaryPropertyClassification>  $classification
     * @param  iterable<RecipeIngredient>  $positions
     * @param  iterable<Ingredient>  $candidates  All catalog matches for the requested product names, including inactive ones.
     * @param  iterable<IngredientAlias>  $aliases  Preloaded aliases of the candidates.
     * @param  array<string, ?bool>  $preferenceFacts  Optional evidence for normalized food_preferences values.
     */
    public function evaluate(
        UserProfile $profile,
        iterable $dictionary,
        array $classification,
        iterable $positions,
        iterable $candidates = [],
        iterable $aliases = [],
        array $preferenceFacts = [],
    ): RecipeCompatibility {
        $canonical = [];
        $labels = [];
        foreach ($dictionary as $property) {
            $type = $property->type->value;
            $key = $type.':'.$property->code;
            $canonical[$type][$property->code] = $key;
            foreach ([$property->name, $property->code, str_replace('_', ' ', $property->code)] as $label) {
                $labels[$type][$this->names->normalize($label)][$key] = $key;
            }
        }

        $products = [];
        $names = [];
        foreach ($candidates as $product) {
            $products[$product->id] = $product->id;
            $names[$product->normalized_name][$product->id] = $product->id;
        }
        foreach ($aliases as $alias) {
            if (isset($products[$alias->ingredient_id])) {
                $names[$alias->normalized_name][$alias->ingredient_id] = $alias->ingredient_id;
            }
        }

        $positionsByProduct = [];
        $unresolvedPositions = [];
        foreach ($positions as $position) {
            if ($position->ingredient_id === null) {
                $unresolvedPositions[] = $position->id;
            } else {
                $positionsByProduct[$position->ingredient_id][] = $position->id;
            }
        }
        $hasPositions = $positionsByProduct !== [] || $unresolvedPositions !== [];

        $requirements = [];
        $preferences = [];
        $diet = $profile->diet_type;
        if ($diet === DietType::Flexitarian->value) {
            $vegetarian = $classification['diet:'.DietType::Vegetarian->value]->status ?? null;
            $preferences[] = ['field' => 'diet_type', 'value' => $diet, 'fulfilled' => match ($vegetarian) {
                PropertyStatus::Present => true,
                PropertyStatus::Absent => false,
                default => null,
            }];
        } elseif ($diet !== null && $diet !== DietType::Omnivore->value) {
            $recognized = DietType::tryFrom($diet) !== null;
            $dietClassification = $recognized ? ($classification['diet:'.$diet] ?? null) : null;
            $requirements[] = $this->propertyRequirement('diet_type', $diet, $dietClassification, $recognized);
        }

        foreach (['allergies' => 'allergen', 'intolerances' => 'intolerance', 'food_restrictions' => 'restriction'] as $field => $type) {
            foreach ($profile->{$field} ?? [] as $value) {
                $normalized = $this->names->normalize($value);
                $matches = array_values($labels[$type][$normalized] ?? []);
                $canonicalKey = $canonical[$type][$value] ?? null;
                $key = $canonicalKey ?? (count($matches) === 1 ? $matches[0] : null);
                $hasPropertyMatch = $key !== null || $matches !== [];
                if ($hasPropertyMatch || $field !== 'food_restrictions') {
                    $requirements[] = $this->propertyRequirement($field, $value, $key === null ? null : ($classification[$key] ?? null), $key !== null);
                }

                if ($field !== 'food_restrictions' || $canonicalKey !== null) {
                    continue;
                }

                $matchingProducts = array_values($names[$normalized] ?? []);
                $explicitProduct = false;
                if (preg_match('/\Aingredient:([1-9][0-9]*)\z/', $normalized, $parts) === 1) {
                    $explicitProduct = true;
                    $matchingProducts = match (true) {
                        isset($positionsByProduct[$parts[1]]) => [(int) $parts[1]],
                        isset($products[$parts[1]]) => [$products[$parts[1]]],
                        default => [],
                    };
                }
                if ($hasPropertyMatch && $matchingProducts === [] && ! $explicitProduct) {
                    continue;
                }
                $productId = count($matchingProducts) === 1 ? $matchingProducts[0] : null;
                $hits = $productId === null ? [] : ($positionsByProduct[$productId] ?? []);
                [$status, $reason, $ids] = match (true) {
                    $productId === null => [Compatibility::Unknown, count($matchingProducts) > 1 ? 'ambiguous_product' : 'unrecognized_requirement', []],
                    $hits !== [] => [Compatibility::Incompatible, 'restricted_product_present', $hits],
                    ! $hasPositions || $unresolvedPositions !== [] => [Compatibility::Unknown, 'incomplete_product_data', $unresolvedPositions],
                    default => [Compatibility::Compatible, 'restricted_product_absent', []],
                };
                sort($ids, SORT_NUMERIC);
                $requirements[] = $this->requirement($field, $value, $status, $reason, productId: $productId, ids: $ids);
            }
        }

        foreach ($profile->food_preferences ?? [] as $value) {
            $preferences[] = ['field' => 'food_preferences', 'value' => $value, 'fulfilled' => $preferenceFacts[$this->names->normalize($value)] ?? null];
        }

        $statuses = array_column($requirements, 'status');
        $status = match (true) {
            in_array(Compatibility::Incompatible, $statuses, true) => Compatibility::Incompatible,
            in_array(Compatibility::Unknown, $statuses, true) => Compatibility::Unknown,
            default => Compatibility::Compatible,
        };

        return new RecipeCompatibility($status, $requirements, $preferences);
    }

    private function propertyRequirement(string $field, string $value, ?DietaryPropertyClassification $classification, bool $recognized): array
    {
        if ($classification === null) {
            return $this->requirement($field, $value, Compatibility::Unknown, $recognized ? 'missing_classification' : 'unrecognized_requirement');
        }

        [$status, $reason] = match ($classification->status) {
            PropertyStatus::Present => $field === 'diet_type'
                ? [Compatibility::Compatible, 'diet_satisfied']
                : [Compatibility::Incompatible, 'confirmed_presence'],
            PropertyStatus::Absent => $field === 'diet_type'
                ? [Compatibility::Incompatible, 'diet_not_satisfied']
                : [Compatibility::Compatible, 'confirmed_absence'],
            PropertyStatus::MayContain => in_array($field, ['allergies', 'intolerances'], true)
                ? [Compatibility::Incompatible, 'potential_presence']
                : [Compatibility::Unknown, 'inconclusive_classification'],
            PropertyStatus::Unknown => [Compatibility::Unknown, 'inconclusive_classification'],
        };

        return $this->requirement($field, $value, $status, $reason, $classification, ids: $classification->decisiveRecipeIngredientIds);
    }

    /** @param list<int> $ids */
    private function requirement(
        string $field,
        string $value,
        Compatibility $status,
        string $reason,
        ?DietaryPropertyClassification $classification = null,
        ?int $productId = null,
        array $ids = [],
    ): array {
        return ['field' => $field, 'value' => $value, 'status' => $status, 'reason' => $reason, 'classification' => $classification,
            'productId' => $productId, 'recipeIngredientIds' => $ids];
    }
}
