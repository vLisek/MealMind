<?php

namespace App\Services\Ingredients;

use App\Enums\DietaryPropertyStatus;
use DomainException;

final class DietaryClassificationConflict extends DomainException
{
    public function __construct(
        public readonly int $ingredientId,
        public readonly int $propertyId,
        public readonly DietaryPropertyStatus $existingStatus,
        public readonly DietaryPropertyStatus $proposedStatus,
        public readonly ?string $existingSource,
        public readonly ?string $proposedSource,
    ) {
        parent::__construct(
            "Conflicting assessment for ingredient {$ingredientId}, property {$propertyId}: {$existingStatus->value} vs {$proposedStatus->value}."
        );
    }
}
