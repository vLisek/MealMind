<?php

namespace App\Services\ThemealDb;

use App\Models\Ingredient;
use App\Services\Ingredients\IngredientCandidateFinder;
use App\Services\Ingredients\IngredientNameNormalizer;

/**
 * Picks the catalog product of an imported ingredient name, or nothing (#52):
 *
 * 1. the reviewed name map, when that USDA product is in the catalog and active;
 * 2. otherwise an exact name or alias match with exactly one active candidate.
 *
 * It never creates products and never chooses between several candidates. A
 * later normalizer (for example a local language model) can replace this class.
 */
class IngredientMatcher
{
    /** @var array<string, ?int> */
    private array $cache = [];

    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
        private readonly IngredientCandidateFinder $finder,
    ) {}

    public function match(string $name): ?int
    {
        $normalized = $this->normalizer->normalize($name);

        if ($normalized === '') {
            return null;
        }

        if (! array_key_exists($normalized, $this->cache)) {
            $this->cache[$normalized] = $this->mapped($normalized) ?? $this->single($normalized);
        }

        return $this->cache[$normalized];
    }

    private function mapped(string $normalized): ?int
    {
        $fdcId = IngredientNameMap::all()[$normalized] ?? null;

        if ($fdcId === null) {
            return null;
        }

        return Ingredient::query()
            ->where('is_active', true)
            ->whereHas('sources', fn ($sources) => $sources->where('source', 'usda_fdc')->where('external_id', $fdcId))
            ->value('id');
    }

    private function single(string $normalized): ?int
    {
        $candidates = $this->finder->findExact($normalized);

        return $candidates->count() === 1 ? $candidates->first()->id : null;
    }
}
