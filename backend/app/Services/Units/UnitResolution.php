<?php

namespace App\Services\Units;

use App\Models\Unit;

/**
 * Outcome of looking a label up. `unit` is set only when exactly one unit fits;
 * an ambiguous label lists every candidate and the caller decides.
 */
final readonly class UnitResolution
{
    /**
     * @param  list<Unit>  $candidates  ordered by ID
     */
    public function __construct(
        public array $candidates,
        public ?Unit $unit,
    ) {}

    public function isResolved(): bool
    {
        return $this->unit !== null;
    }

    public function isAmbiguous(): bool
    {
        return $this->unit === null && $this->candidates !== [];
    }

    public function isUnknown(): bool
    {
        return $this->candidates === [];
    }
}
