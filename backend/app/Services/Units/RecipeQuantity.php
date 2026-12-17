<?php

namespace App\Services\Units;

use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Models\RecipeIngredient;
use App\Services\Ingredients\DecimalParser;
use Brick\Math\BigDecimal;

/**
 * The quantity of a recipe ingredient, which must be positive when present.
 * Conversions on their own accept 0; recipe ingredients do not.
 */
final class RecipeQuantity
{
    public function __construct(
        private readonly DecimalParser $parser,
    ) {}

    /**
     * @return string|null canonical decimal text, null when no quantity is set
     *
     * @throws InvalidDecimalValue when the quantity is not a positive decimal of at most 6 places
     */
    public function of(RecipeIngredient $ingredient): ?string
    {
        // The raw value: the `decimal:6` cast would round excess places away.
        $raw = $ingredient->getAttributes()['quantity'] ?? null;

        if ($raw === null) {
            return null;
        }

        if (is_float($raw)) {
            throw new InvalidDecimalValue(InvalidDecimalValue::NOT_NUMERIC);
        }

        $quantity = $this->parser->parse((string) $raw, 14, 6);

        if (BigDecimal::of($quantity)->isZero()) {
            throw new InvalidDecimalValue(InvalidDecimalValue::OUT_OF_RANGE);
        }

        return $quantity;
    }
}
