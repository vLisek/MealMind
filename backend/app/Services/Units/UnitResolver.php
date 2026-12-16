<?php

namespace App\Services\Units;

use App\Enums\MeasurementSystem;
use App\Models\Unit;

/**
 * Finds the active unit behind a written label through `unit_aliases` only.
 * Unit codes are internal identifiers and are not matched: "tsp" is a code of
 * the metric spoon but an ambiguous English label.
 */
final class UnitResolver
{
    public function __construct(
        private readonly UnitAliasNormalizer $normalizer,
    ) {}

    public function resolve(string $label, ?MeasurementSystem $system = null): UnitResolution
    {
        $normalized = $this->normalizer->normalize($label);

        if ($normalized === '') {
            return new UnitResolution([], null);
        }

        // Inactive units still make a label ambiguous: switching one off must not
        // silently decide what the label means.
        $matches = Unit::query()
            ->whereHas('aliases', fn ($aliases) => $aliases->where('normalized_alias', $normalized))
            ->orderBy('id')
            ->get();

        $candidates = $matches->where('is_active', true)->values()->all();

        if ($matches->count() === 1) {
            return new UnitResolution($candidates, $candidates[0] ?? null);
        }

        if ($system === null) {
            return new UnitResolution($candidates, null);
        }

        $definitions = UnitDictionary::definitions();
        $matching = array_values(array_filter(
            $candidates,
            static fn (Unit $unit): bool => ($definitions[$unit->code]['system'] ?? null) === $system,
        ));

        return new UnitResolution($candidates, count($matching) === 1 ? $matching[0] : null);
    }
}
