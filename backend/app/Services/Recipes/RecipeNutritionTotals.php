<?php

namespace App\Services\Recipes;

use App\Enums\NutrientField;
use App\Enums\RecipeNutritionStatus;
use App\Models\IngredientNutrition;
use Brick\Math\BigRational;

final class RecipeNutritionTotals
{
    /** @var array<string, BigRational> */
    private array $sums;

    /** @var array<string, int> */
    private array $counts;

    public function __construct(private readonly int $ingredientCount)
    {
        $fields = NutrientField::values();
        $this->sums = array_fill_keys($fields, BigRational::of(0));
        $this->counts = array_fill_keys($fields, 0);
    }

    /**
     * Adds each known value whose mass is available, and reports missing fields.
     *
     * @return list<string>
     */
    public function add(IngredientNutrition $nutrition, ?BigRational $grams): array
    {
        $missingFields = [];
        $massFactor = $grams?->dividedBy(100);

        foreach (array_keys($this->sums) as $field) {
            $per100g = $nutrition->getAttribute($field);
            if ($per100g === null) {
                $missingFields[] = $field;
            } elseif ($massFactor !== null) {
                $this->sums[$field] = $this->sums[$field]->plus($massFactor->multipliedBy($per100g));
                $this->counts[$field]++;
            }
        }

        return $missingFields;
    }

    public function forFactor(?BigRational $factor): NutritionBreakdown
    {
        $nutrients = [];
        $knownFields = 0;
        $completeFields = 0;

        foreach ($this->sums as $field => $sum) {
            $count = $factor === null ? 0 : $this->counts[$field];
            $status = match (true) {
                $count === 0 => RecipeNutritionStatus::Unavailable,
                $count === $this->ingredientCount => RecipeNutritionStatus::Complete,
                default => RecipeNutritionStatus::Partial,
            };
            $nutrients[$field] = [
                'value' => $count === 0 ? null : $factor?->multipliedBy($sum),
                'status' => $status,
            ];
            $knownFields += (int) ($status !== RecipeNutritionStatus::Unavailable);
            $completeFields += (int) ($status === RecipeNutritionStatus::Complete);
        }

        return new NutritionBreakdown(
            match (true) {
                $knownFields === 0 => RecipeNutritionStatus::Unavailable,
                $completeFields === count($this->sums) => RecipeNutritionStatus::Complete,
                default => RecipeNutritionStatus::Partial,
            },
            $nutrients,
        );
    }
}
