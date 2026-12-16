<?php

namespace App\Services\Units;

use App\Enums\ConversionFailure;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Models\RecipeIngredient;
use App\Models\Unit;

/**
 * Fills the derived `normalized_quantity` / `normalized_unit_id` pair of a
 * recipe ingredient. Call it whenever `quantity` or `unit_id` changes; clients
 * never send these two fields.
 *
 * The result is the quantity in the base unit of the same dimension, computed
 * from standard unit factors only. Product data is left out on purpose, so a
 * changed density or product conversion never makes stored values stale.
 */
final class RecipeIngredientNormalizer
{
    public function __construct(
        private readonly UnitConversionService $conversions,
    ) {}

    /**
     * Sets or clears both fields without saving. The source fields are untouched.
     *
     * @return ConversionFailure|null why the pair was cleared, null when it was filled
     *
     * @throws InvalidDecimalValue when the quantity is not a positive decimal of at most 6 places
     */
    public function apply(RecipeIngredient $ingredient): ?ConversionFailure
    {
        // The raw value: the `decimal:6` cast would round excess places away.
        $quantity = $ingredient->getAttributes()['quantity'] ?? null;

        if (is_float($quantity)) {
            throw new InvalidDecimalValue(InvalidDecimalValue::NOT_NUMERIC);
        }

        $unit = $ingredient->unit_id === null ? null : Unit::query()->findOrFail($ingredient->unit_id);
        $base = Unit::query()
            ->where('dimension', $unit?->dimension->value ?? 'mass')
            ->where('is_base', true)
            ->firstOrFail();

        $result = $this->conversions->convert($quantity === null ? null : (string) $quantity, $unit, $base);

        if ($result->exact?->isZero()) {
            throw new InvalidDecimalValue(InvalidDecimalValue::OUT_OF_RANGE);
        }

        $ingredient->normalized_quantity = $result->quantity;
        $ingredient->normalized_unit_id = $result->isConverted() ? $base->id : null;
        $ingredient->unsetRelation('normalizedUnit');

        return $result->failure;
    }
}
