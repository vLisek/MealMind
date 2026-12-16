<?php

namespace App\Services\Units;

use App\Enums\ConversionFailure;
use App\Enums\ConversionStatus;
use App\Models\Unit;
use Brick\Math\BigRational;

/**
 * Outcome of a conversion. When it failed, `exact` and `quantity` are null and
 * `failure` says why; the source values are always kept.
 */
final readonly class ConversionResult
{
    /**
     * @param  list<ConversionFactor>  $factors
     */
    private function __construct(
        public ConversionStatus $status,
        public string|BigRational|null $sourceQuantity,
        public ?Unit $sourceUnit,
        public Unit $targetUnit,
        /** Unrounded value, for further arithmetic. */
        public ?BigRational $exact,
        /** `exact` rounded half up to 6 decimal places. */
        public ?string $quantity,
        public ?ConversionFailure $failure,
        public array $factors,
    ) {}

    /**
     * @param  list<ConversionFactor>  $factors
     */
    public static function converted(
        string|BigRational|null $sourceQuantity,
        Unit $sourceUnit,
        Unit $targetUnit,
        BigRational $exact,
        string $quantity,
        array $factors,
    ): self {
        return new self(ConversionStatus::Converted, $sourceQuantity, $sourceUnit, $targetUnit, $exact, $quantity, null, $factors);
    }

    public static function unconvertible(
        ConversionFailure $failure,
        string|BigRational|null $sourceQuantity,
        ?Unit $sourceUnit,
        Unit $targetUnit,
    ): self {
        return new self(ConversionStatus::Unconvertible, $sourceQuantity, $sourceUnit, $targetUnit, null, null, $failure, []);
    }

    public function isConverted(): bool
    {
        return $this->status === ConversionStatus::Converted;
    }
}
