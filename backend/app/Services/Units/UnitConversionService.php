<?php

namespace App\Services\Units;

use App\Enums\ConversionFactorType;
use App\Enums\ConversionFailure;
use App\Enums\UnitDimension;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Exceptions\Units\InvalidUnitConversionDefinition;
use App\Models\Ingredient;
use App\Models\IngredientUnitConversion;
use App\Models\Unit;
use App\Services\Ingredients\DecimalParser;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Log;

/**
 * The only place that converts quantities (#46). Contract: docs/unit-conversion.md.
 *
 * Within one dimension only `units.conversion_factor` counts. Across dimensions,
 * or for a unit without a factor, product data is used in this order: the
 * conversion of that very unit, then density, then the data of one piece (for
 * standard count units such as a dozen). Arithmetic is exact (rationals); only
 * `ConversionResult::$quantity` is rounded.
 */
final class UnitConversionService
{
    private const SCALE = 6;

    /** First value that no longer fits NUMERIC(14,6). */
    private const LIMIT = '100000000';

    private ?Unit $gram = null;

    public function __construct(
        private readonly DecimalParser $parser,
    ) {}

    /**
     * @param  string|BigRational|null  $quantity  decimal text (at most 6 places) or an exact value from an earlier step
     *
     * @throws InvalidDecimalValue when the quantity is negative, not a decimal or too precise
     */
    public function convert(
        string|BigRational|null $quantity,
        ?Unit $unit,
        Unit $target,
        ?Ingredient $ingredient = null,
    ): ConversionResult {
        $value = $this->value($quantity);

        $fail = static fn (ConversionFailure $failure): ConversionResult => ConversionResult::unconvertible(
            $failure,
            $quantity,
            $unit,
            $target,
        );

        if ($value === null) {
            return $fail(ConversionFailure::MissingQuantity);
        }

        if ($unit === null) {
            return $fail(ConversionFailure::MissingUnit);
        }

        if ($unit->is($target)) {
            return $this->result($quantity, $unit, $target, $value, []);
        }

        if ($unit->dimension === $target->dimension
            && $unit->conversion_factor !== null
            && $target->conversion_factor !== null) {
            return $this->result(
                $quantity,
                $unit,
                $target,
                $value->multipliedBy($unit->conversion_factor)->dividedBy($target->conversion_factor),
                [$this->standard($unit), $this->standard($target)],
            );
        }

        if ($ingredient === null) {
            return $fail($unit->dimension === $target->dimension
                ? ConversionFailure::MissingIngredient
                : ConversionFailure::IncompatibleUnits);
        }

        $ingredient->loadMissing('unitConversions.unit');
        $this->reportOverrides($ingredient, $unit, $target);

        $sizes = [];

        foreach ([UnitDimension::Mass, UnitDimension::Volume] as $axis) {
            $sizes[$axis->value] = [
                $this->size($unit, $axis, $ingredient),
                $this->size($target, $axis, $ingredient),
            ];
        }

        $usable = array_values(array_filter($sizes, static fn (array $pair): bool => $pair[0] !== null && $pair[1] !== null));

        if ($usable === []) {
            $sourceKnown = $sizes['mass'][0] !== null || $sizes['volume'][0] !== null;
            $targetKnown = $sizes['mass'][1] !== null || $sizes['volume'][1] !== null;

            return $fail($ingredient->density_g_per_ml === null && $sourceKnown && $targetKnown
                ? ConversionFailure::MissingDensity
                : ConversionFailure::MissingUnitConversion);
        }

        // A measured pair beats one derived from density.
        $pair = $usable[0];

        foreach ($usable as $candidate) {
            if (! $candidate[0]['density'] && ! $candidate[1]['density']) {
                $pair = $candidate;
                break;
            }
        }

        return $this->result(
            $quantity,
            $unit,
            $target,
            $value->multipliedBy($pair[0]['value'])->dividedBy($pair[1]['value']),
            array_values(array_unique([...$pair[0]['factors'], ...$pair[1]['factors']], SORT_REGULAR)),
        );
    }

    /**
     * Grams of the given amount, for nutrition calculations (#48).
     */
    public function toGrams(
        string|BigRational|null $quantity,
        ?Unit $unit,
        ?Ingredient $ingredient = null,
    ): ConversionResult {
        $this->gram ??= Unit::query()
            ->where('dimension', UnitDimension::Mass->value)
            ->where('is_base', true)
            ->firstOrFail();

        return $this->convert($quantity, $unit, $this->gram, $ingredient);
    }

    private function value(string|BigRational|null $quantity): ?BigRational
    {
        if ($quantity instanceof BigRational) {
            if ($quantity->isNegative()) {
                throw new InvalidDecimalValue(InvalidDecimalValue::NEGATIVE);
            }

            return $quantity;
        }

        return $quantity === null
            ? null
            : BigRational::of($this->parser->parse($quantity, 14, self::SCALE));
    }

    /**
     * @param  list<ConversionFactor>  $factors
     */
    private function result(
        string|BigRational|null $quantity,
        Unit $unit,
        Unit $target,
        BigRational $exact,
        array $factors,
    ): ConversionResult {
        $rounded = $exact->toScale(self::SCALE, RoundingMode::HalfUp);

        if (($rounded->isZero() && ! $exact->isZero()) || $rounded->isGreaterThanOrEqualTo(self::LIMIT)) {
            return ConversionResult::unconvertible(ConversionFailure::ResultOutOfRange, $quantity, $unit, $target);
        }

        return ConversionResult::converted($quantity, $unit, $target, $exact, (string) $rounded, $factors);
    }

    /**
     * Grams or millilitres in one unit of this product.
     *
     * @return array{value: BigRational, factors: list<ConversionFactor>, density: bool}|null
     */
    private function size(Unit $unit, UnitDimension $axis, Ingredient $ingredient): ?array
    {
        $measured = $this->measured($unit, $axis, $ingredient);

        if ($measured !== null) {
            return $measured;
        }

        $density = $ingredient->density_g_per_ml;
        $other = $axis === UnitDimension::Mass ? UnitDimension::Volume : UnitDimension::Mass;
        $known = $density === null ? null : $this->measured($unit, $other, $ingredient);

        if ($known !== null) {
            return [
                'value' => $axis === UnitDimension::Mass
                    ? $known['value']->multipliedBy($density)
                    : $known['value']->dividedBy($density),
                'factors' => [...$known['factors'], new ConversionFactor(ConversionFactorType::ProductDensity, $density)],
                'density' => true,
            ];
        }

        if ($unit->dimension !== UnitDimension::Count || $unit->is_base || $unit->conversion_factor === null) {
            return null;
        }

        $piece = $ingredient->unitConversions
            ->first(fn (IngredientUnitConversion $entry): bool => $entry->unit->is_base
                && $entry->unit->dimension === UnitDimension::Count)
            ?->unit;
        $single = $piece === null ? null : $this->size($piece, $axis, $ingredient);

        if ($single === null) {
            return null;
        }

        return [
            'value' => $single['value']->multipliedBy($unit->conversion_factor),
            'factors' => [$this->standard($unit), ...$single['factors']],
            'density' => $single['density'],
        ];
    }

    /**
     * A size that needs no density: the standard factor of the unit, otherwise
     * the product conversion recorded for it.
     *
     * @return array{value: BigRational, factors: list<ConversionFactor>, density: bool}|null
     */
    private function measured(Unit $unit, UnitDimension $axis, Ingredient $ingredient): ?array
    {
        $entry = $ingredient->unitConversions->firstWhere('unit_id', $unit->id);
        [$amount, $type] = $axis === UnitDimension::Mass
            ? [$entry?->grams_per_unit, ConversionFactorType::ProductGramsPerUnit]
            : [$entry?->milliliters_per_unit, ConversionFactorType::ProductMillilitersPerUnit];

        // The standard factor wins even over a stored value that contradicts it.
        if (UnitConversionRules::overridesStandard($unit, $axis)) {
            return [
                'value' => BigRational::of($unit->conversion_factor),
                'factors' => [$this->standard($unit)],
                'density' => false,
            ];
        }

        if ($amount === null) {
            return null;
        }

        return [
            'value' => BigRational::of($amount),
            'factors' => [new ConversionFactor($type, $amount, $unit->code, $entry->source)],
            'density' => false,
        ];
    }

    private function reportOverrides(Ingredient $ingredient, Unit ...$units): void
    {
        foreach ($units as $unit) {
            $entry = $ingredient->unitConversions->firstWhere('unit_id', $unit->id);

            if ($entry === null) {
                continue;
            }

            try {
                UnitConversionRules::assertValid($unit, $entry->grams_per_unit, $entry->milliliters_per_unit);
            } catch (InvalidUnitConversionDefinition $exception) {
                Log::warning('Ignored a product conversion that overrides a standard unit factor.', [
                    'ingredient_unit_conversion_id' => $entry->id,
                    'field' => $exception->field,
                    'unit' => $exception->unitCode,
                ]);
            }
        }
    }

    private function standard(Unit $unit): ConversionFactor
    {
        return new ConversionFactor(ConversionFactorType::UnitStandard, $unit->conversion_factor, $unit->code);
    }
}
