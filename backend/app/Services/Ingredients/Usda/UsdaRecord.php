<?php

namespace App\Services\Ingredients\Usda;

/**
 * One product of the dataset after mapping and validation. A record with a
 * `$error` is not written at all, even if only one of its values is wrong.
 */
final class UsdaRecord
{
    /**
     * @param  array<string, string|null>  $nutrition  keyed by NutrientField value
     */
    public function __construct(
        public readonly string $externalId,
        public readonly string $name,
        public readonly string $normalizedName,
        public readonly array $nutrition,
        public readonly ?string $error = null,
    ) {}
}
