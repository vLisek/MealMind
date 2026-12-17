<?php

namespace App\Services\Units;

use App\Services\Ingredients\IngredientNameNormalizer;

/**
 * The single source of `unit_aliases.normalized_alias`: the catalog name rules
 * (NFKC, lower case, collapsed spaces, Polish letters folded) without dots, so
 * "szt.", "Szt" and "fl. oz." match.
 */
final class UnitAliasNormalizer
{
    public function __construct(
        private readonly IngredientNameNormalizer $names,
    ) {}

    public function normalize(string $label): string
    {
        return $this->names->normalize(str_replace('.', ' ', $this->names->normalize($label)));
    }
}
