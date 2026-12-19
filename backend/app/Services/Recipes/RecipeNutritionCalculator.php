<?php

namespace App\Services\Recipes;

use App\Enums\NutrientField;
use App\Exceptions\Units\InvalidServings;
use App\Services\Units\RecipeQuantity;
use App\Services\Units\UnitConversionService;
use Brick\Math\BigRational;
use RuntimeException;

final class RecipeNutritionCalculator
{
    private const ALL_SCOPES = ['total', 'per_serving', 'for_target_servings'];

    private const PORTION_SCOPES = ['per_serving', 'for_target_servings'];

    public function __construct(
        private readonly RecipeNutritionReader $reader,
        private readonly RecipeQuantity $quantities,
        private readonly UnitConversionService $conversions,
        private readonly RecipeScaler $scaler,
    ) {}

    public function calculate(int|RecipeNutritionSnapshot $recipeId, ?int $targetServings = null): RecipeNutrition
    {
        if ($targetServings !== null && $targetServings < 1) {
            throw new InvalidServings;
        }

        $snapshot = is_int($recipeId) ? $this->reader->read($recipeId) : $recipeId;
        $recipe = $snapshot->recipe;
        $baseServings = $recipe->servings;
        $targetServings = $baseServings === null ? null : ($targetServings ?? $baseServings);
        $fields = NutrientField::values();
        $ingredientCount = $recipe->ingredients->count();
        $totals = new RecipeNutritionTotals($ingredientCount);
        $issues = [];

        if ($ingredientCount === 0) {
            $issues[] = $this->issue('no_ingredients', null, $fields);
        }

        if ($baseServings === null) {
            $issues[] = $this->issue('missing_servings', null, $fields, self::PORTION_SCOPES);
        }

        foreach ($recipe->ingredients as $row) {
            $quantity = $this->quantities->of($row);
            $product = $row->ingredient;

            if ($product === null) {
                $issues[] = $this->issue('missing_ingredient', $row->id, $fields);

                continue;
            }

            $gram = $snapshot->gram ?? throw new RuntimeException('No base unit for [mass]: run UnitSeeder.');
            $grams = $this->conversions->convert($quantity, $row->unit, $gram, $product);
            if ($grams->failure !== null) {
                $issues[] = $this->issue($grams->failure->value, $row->id, $fields);
            }

            $nutrition = $product->nutrition;
            if ($nutrition === null) {
                $issues[] = $this->issue('missing_nutrition', $row->id, $fields);

                continue;
            }

            $missingFields = $totals->add($nutrition, $grams->exact);
            if ($missingFields !== []) {
                $issues[] = $this->issue('missing_nutrient', $row->id, $missingFields);
            }
        }

        // All supported gram conversions are proportional to the source quantity.
        // Scaling the exact sums avoids the rounding and display limits of scaled ingredient quantities.
        return new RecipeNutrition(
            $recipe->id,
            $baseServings,
            $targetServings,
            $totals->forFactor(BigRational::of(1)),
            $totals->forFactor($baseServings === null ? null : $this->scaler->factor($baseServings, 1)),
            $totals->forFactor(
                $baseServings === null ? null : $this->scaler->factor($baseServings, $targetServings ?? $baseServings),
            ),
            $issues,
        );
    }

    /**
     * @param  list<string>  $nutrients
     * @param  list<string>  $scopes
     * @return array{code: string, recipe_ingredient_id: int|null, nutrients: list<string>, scopes: list<string>}
     */
    private function issue(string $code, ?int $ingredientId, array $nutrients, array $scopes = self::ALL_SCOPES): array
    {
        return [
            'code' => $code,
            'recipe_ingredient_id' => $ingredientId,
            'nutrients' => $nutrients,
            'scopes' => $scopes,
        ];
    }
}
