<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Get(
    path: '/ingredients',
    operationId: 'listIngredients',
    summary: 'Lista aktywnych produktów katalogu',
    description: 'Zwraca wyłącznie aktywne produkty; filtry działają przed paginacją. Nieznany parametr zwraca HTTP 422, pusty jest pomijany. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Ingredients'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/IngredientQuery'),
        new OA\Parameter(ref: '#/components/parameters/IngredientPage'),
        new OA\Parameter(ref: '#/components/parameters/IngredientPerPage'),
        new OA\Parameter(ref: '#/components/parameters/IngredientSort'),
        new OA\Parameter(ref: '#/components/parameters/IngredientDirection'),
        new OA\Parameter(ref: '#/components/parameters/IngredientNutritionStatus'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Strona listy produktów.',
            content: new OA\Schema(
                ref: '#/components/schemas/IngredientListResponse'
            )
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
        ),
        new OA\Response(
            response: 422,
            ref: '#/components/responses/UnprocessableEntity'
        ),
        new OA\Response(
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
#[OA\Operation\Get(
    path: '/ingredients/{ingredient}',
    operationId: 'getIngredient',
    summary: 'Szczegóły produktu',
    description: 'Zwraca produkt po ID, także nieaktywny, aby istniejące przepisy mogły go odczytać. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Ingredients'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/IngredientId'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Szczegóły produktu.',
            content: new OA\Schema(
                ref: '#/components/schemas/IngredientResponse'
            )
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
        ),
        new OA\Response(
            response: 404,
            ref: '#/components/responses/NotFound'
        ),
        new OA\Response(
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
#[OA\Operation\Get(
    path: '/admin/ingredients',
    operationId: 'listAdminIngredients',
    summary: 'Lista wszystkich produktów (administrator)',
    description: 'Zwraca produkty aktywne i nieaktywne z dodatkowymi filtrami is_active i source. Wymaga roli administratora; dla innych użytkowników HTTP 403. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Admin Ingredients'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/IngredientQuery'),
        new OA\Parameter(ref: '#/components/parameters/IngredientPage'),
        new OA\Parameter(ref: '#/components/parameters/IngredientPerPage'),
        new OA\Parameter(ref: '#/components/parameters/IngredientSort'),
        new OA\Parameter(ref: '#/components/parameters/IngredientDirection'),
        new OA\Parameter(ref: '#/components/parameters/IngredientNutritionStatus'),
        new OA\Parameter(ref: '#/components/parameters/IngredientIsActive'),
        new OA\Parameter(ref: '#/components/parameters/IngredientOrigin'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Strona listy produktów.',
            content: new OA\Schema(
                ref: '#/components/schemas/IngredientListResponse'
            )
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/Forbidden'
        ),
        new OA\Response(
            response: 422,
            ref: '#/components/responses/UnprocessableEntity'
        ),
        new OA\Response(
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
#[OA\Operation\Get(
    path: '/admin/ingredients/{ingredient}',
    operationId: 'getAdminIngredient',
    summary: 'Szczegóły produktu z metadanymi źródeł',
    description: 'Zwraca szczegóły produktu wraz z metadanymi źródeł zewnętrznych. Wymaga roli administratora; dla innych użytkowników HTTP 403. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Admin Ingredients'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/IngredientId'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Szczegóły produktu.',
            content: new OA\Schema(
                ref: '#/components/schemas/AdminIngredientResponse'
            )
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/Forbidden'
        ),
        new OA\Response(
            response: 404,
            ref: '#/components/responses/NotFound'
        ),
        new OA\Response(
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
#[OA\Operation\Post(
    path: '/admin/ingredients',
    operationId: 'createIngredient',
    summary: 'Utworzenie produktu ręcznego',
    description: 'Tworzy produkt wraz z aliasami i żywieniem w jednej transakcji. Wymaga roli administratora; dla innych użytkowników HTTP 403. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Admin Ingredients'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/CreateIngredientRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 201,
            description: 'Utworzony produkt.',
            content: new OA\Schema(
                ref: '#/components/schemas/AdminIngredientResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/Forbidden'
        ),
        new OA\Response(
            response: 422,
            ref: '#/components/responses/UnprocessableEntity'
        ),
        new OA\Response(
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
#[OA\Operation\Patch(
    path: '/admin/ingredients/{ingredient}',
    operationId: 'updateIngredient',
    summary: 'Częściowa aktualizacja produktu',
    description: 'Zmienia tylko przekazane pola w jednej transakcji. Przesłanie tych samych danych nie zmienia znaczników czasu ani źródła żywienia. Wymaga roli administratora; dla innych użytkowników HTTP 403. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Admin Ingredients'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/IngredientId'),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/UpdateIngredientRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Zaktualizowany produkt.',
            content: new OA\Schema(
                ref: '#/components/schemas/AdminIngredientResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/Forbidden'
        ),
        new OA\Response(
            response: 404,
            ref: '#/components/responses/NotFound'
        ),
        new OA\Response(
            response: 422,
            ref: '#/components/responses/UnprocessableEntity'
        ),
        new OA\Response(
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
#[OA\Operation\Delete(
    path: '/admin/ingredients/{ingredient}',
    operationId: 'deleteIngredient',
    summary: 'Usunięcie produktu',
    description: 'Usuwa produkt wraz z aliasami, źródłami i żywieniem. Produkt użyty w przepisie zwraca HTTP 409. Wymaga roli administratora; dla innych użytkowników HTTP 403. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Admin Ingredients'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/IngredientId'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Produkt został usunięty.',
            content: new OA\Schema(
                ref: '#/components/schemas/IngredientDeletedResponse'
            )
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/Forbidden'
        ),
        new OA\Response(
            response: 404,
            ref: '#/components/responses/NotFound'
        ),
        new OA\Response(
            response: 409,
            ref: '#/components/responses/IngredientInUse'
        ),
        new OA\Response(
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
final class IngredientEndpoints {}
