<?php

namespace App\OpenApi\Parameters;

use OpenApi\Spec as OA;

#[OA\Parameter(
    component: 'AuthCsrfHeader',
    name: 'X-MealMind-CSRF',
    in: 'header',
    required: true,
    description: 'Wymagany nagłówek ochrony przed CSRF. Żądanie musi również zawierać Content-Type: application/json oraz Origin zgodny z konfiguracją CORS.',
    schema: new OA\Schema(
        type: 'string',
        const: '1'
    ),
    example: '1'
)]
final class AuthParameters {}
