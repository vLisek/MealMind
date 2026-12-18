<?php

namespace App\Services\Recipes;

final readonly class ValidatedRecipeImage
{
    public function __construct(
        public string $mimeType,
        public string $extension,
        public int $sizeBytes,
        public int $width,
        public int $height,
    ) {}
}
