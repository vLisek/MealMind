<?php

namespace App\OpenApi\Responses;

use OpenApi\Spec as OA;

#[OA\Response(
    component: 'IngredientInUse',
    description: 'Produkt jest użyty w przepisie i nie może zostać usunięty. Można go zdezaktywować przez PATCH z is_active=false.',
    headers: [
        new OA\Header(
            header: 'Cache-Control',
            ref: '#/components/headers/CacheControlNoStore'
        ),
    ],
    content: new OA\MediaType(
        mediaType: 'application/json',
        schema: new OA\Schema(
            ref: '#/components/schemas/ApiError'
        ),
        example: [
            'error' => [
                'code' => 'ingredient_in_use',
                'message' => 'The ingredient is used by recipes and cannot be deleted. Deactivate it instead.',
            ],
        ]
    )
)]
final class IngredientResponses {}
