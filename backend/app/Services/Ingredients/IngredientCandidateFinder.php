<?php

namespace App\Services\Ingredients;

use App\Models\Ingredient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Shared lookup of catalog products whose main name or alias matches a name
 * exactly after normalization.
 *
 * It returns every candidate and never picks one: several products may share a
 * name, and even a single match is not a confirmed identity (#52).
 */
final class IngredientCandidateFinder
{
    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
    ) {}

    /**
     * @return Collection<int, Ingredient> ordered by ID, without duplicates
     */
    public function findExact(string $name, bool $activeOnly = true): Collection
    {
        $normalized = $this->normalizer->normalize($name);

        if ($normalized === '') {
            return new Collection;
        }

        return Ingredient::query()
            ->when($activeOnly, fn (Builder $query) => $query->where('is_active', true))
            ->where(fn (Builder $query) => $query
                ->where('normalized_name', $normalized)
                ->orWhereHas('aliases', fn (Builder $aliases) => $aliases->where('normalized_name', $normalized)))
            ->orderBy('id')
            ->get();
    }
}
