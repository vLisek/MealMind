<?php

namespace App\Services\Dietary;

use App\Enums\DietaryPropertyStatus;

final readonly class DietaryClassificationReason
{
    public function __construct(
        public string $kind,
        public DietaryPropertyStatus $status,
        public ?string $propertyCode = null,
        public ?string $source = null,
        public ?int $recipeIngredientId = null,
    ) {}

    public function atRecipeIngredient(int $id): self
    {
        return new self($this->kind, $this->status, $this->propertyCode, $this->source, $id);
    }
}
