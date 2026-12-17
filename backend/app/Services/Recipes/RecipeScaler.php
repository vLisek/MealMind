<?php

namespace App\Services\Recipes;

use App\Enums\ScalingFailure;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Exceptions\Units\InvalidServings;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Services\Units\RecipeQuantity;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * Proportional scaling of recipe quantities (#46). Reads the recipe, returns new
 * values and writes nothing.
 */
final class RecipeScaler
{
    private const SCALE = 6;

    /** First value that no longer fits NUMERIC(14,6). */
    private const LIMIT = '100000000';

    public function __construct(
        private readonly RecipeQuantity $quantities,
    ) {}

    /**
     * @throws InvalidServings
     */
    public function factor(int $baseServings, int $targetServings): BigRational
    {
        if ($baseServings < 1 || $targetServings < 1) {
            throw new InvalidServings;
        }

        return BigRational::of($targetServings)->dividedBy($baseServings);
    }

    /**
     * @throws InvalidServings
     * @throws InvalidDecimalValue when a quantity set on an unsaved ingredient is invalid or not positive
     */
    public function scale(Recipe $recipe, int $targetServings): ScaledRecipe
    {
        $base = $recipe->servings;

        if ($targetServings < 1) {
            throw new InvalidServings;
        }

        if ($base === null) {
            return new ScaledRecipe(null, $targetServings, null, [], ScalingFailure::MissingServings);
        }

        $factor = $this->factor($base, $targetServings);
        $recipe->loadMissing('ingredients');

        return new ScaledRecipe(
            $base,
            $targetServings,
            $factor,
            $recipe->ingredients
                ->map(fn (RecipeIngredient $ingredient): ScaledIngredient => $this->ingredient($ingredient, $factor))
                ->values()
                ->all(),
        );
    }

    private function ingredient(RecipeIngredient $ingredient, BigRational $factor): ScaledIngredient
    {
        $quantity = $this->quantities->of($ingredient);

        if ($quantity === null) {
            return new ScaledIngredient($ingredient, null, null, ScalingFailure::MissingQuantity);
        }

        $exact = BigRational::of($quantity)->multipliedBy($factor);
        $rounded = $exact->toScale(self::SCALE, RoundingMode::HalfUp);

        if (($rounded->isZero() && ! $exact->isZero()) || $rounded->isGreaterThanOrEqualTo(self::LIMIT)) {
            return new ScaledIngredient($ingredient, null, null, ScalingFailure::ResultOutOfRange);
        }

        return new ScaledIngredient($ingredient, $exact, (string) $rounded, null);
    }
}
