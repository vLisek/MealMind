<?php

namespace App\Services\Dietary;

use App\Enums\DietaryPropertyStatus;
use App\Enums\DietaryPropertyType;

final readonly class DietaryPropertyClassification
{
    /**
     * @param  list<DietaryClassificationReason>  $reasons
     * @param  list<int>  $decisiveRecipeIngredientIds
     */
    public function __construct(
        public DietaryPropertyType $type,
        public string $code,
        public DietaryPropertyStatus $status,
        public array $reasons,
        public array $decisiveRecipeIngredientIds = [],
    ) {}
}
