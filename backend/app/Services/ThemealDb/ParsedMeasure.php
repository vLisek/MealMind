<?php

namespace App\Services\ThemealDb;

/**
 * Outcome of reading one measure text. `quantity` is a decimal with 6 places or
 * null when the text does not state it reliably; `unitCode` is a code of the
 * unit dictionary or null.
 */
final readonly class ParsedMeasure
{
    private function __construct(
        public MeasureStatus $status,
        public ?string $quantity = null,
        public ?string $unitCode = null,
    ) {}

    public static function parsed(string $quantity, string $unitCode): self
    {
        return new self(MeasureStatus::Parsed, $quantity, $unitCode);
    }

    public static function without(MeasureStatus $status): self
    {
        return new self($status);
    }
}
