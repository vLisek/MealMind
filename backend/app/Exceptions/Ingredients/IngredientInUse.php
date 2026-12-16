<?php

namespace App\Exceptions\Ingredients;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A product referenced by a recipe cannot be deleted (HTTP 409); it can only be
 * deactivated.
 */
class IngredientInUse extends RuntimeException implements ShouldntReport
{
    public function __construct()
    {
        parent::__construct('The ingredient is used by recipes and cannot be deleted. Deactivate it instead.');
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'ingredient_in_use',
                'message' => $this->getMessage(),
            ],
        ], 409, ['Cache-Control' => 'no-store']);
    }
}
