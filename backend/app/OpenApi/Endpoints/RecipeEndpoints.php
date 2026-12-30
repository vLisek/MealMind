<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Get(
    path: '/units',
    operationId: 'listUnits',
    summary: 'Słownik aktywnych jednostek miary',
    description: 'Zwraca aktywne jednostki miary ze wspólnego słownika, opcjonalnie przefiltrowane według grupy (mass, volume, count). Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Dictionaries'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/UnitDimensionFilter'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Lista aktywnych jednostek miary.',
            content: new OA\Schema(ref: '#/components/schemas/UnitListResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipe-categories',
    operationId: 'listRecipeCategories',
    summary: 'Słownik kategorii przepisów',
    description: 'Zwraca współdzielony słownik kategorii przepisów uporządkowany alfabetycznie. Dostępny dla gości i zalogowanych użytkowników; niepoprawny token Bearer zwraca HTTP 401. Limit: 60 żądań na minutę (public-catalog).',
    tags: ['Dictionaries'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Lista kategorii przepisów.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeCategoryListResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipe-tags',
    operationId: 'listRecipeTags',
    summary: 'Wyszukiwanie współdzielonych tagów przepisów',
    description: 'Zwraca istniejące tagi przepisów pasujące do zapytania q (słownik używany w formularzu książki kucharskiej). Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Dictionaries'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeTagQuery'),
        new OA\Parameter(ref: '#/components/parameters/RecipeTagLimit'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Lista pasujących tagów.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeTagListResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/public/tags',
    operationId: 'listPublicRecipeTags',
    summary: 'Wyszukiwanie tagów przypisanych do publicznych przepisów',
    description: 'Zwraca wyłącznie tagi przypisane do co najmniej jednego publicznie widocznego przepisu. Dostępny dla gości i zalogowanych użytkowników; niepoprawny token Bearer zwraca HTTP 401. Limit: 60 żądań na minutę (public-catalog).',
    tags: ['Dictionaries'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeTagQuery'),
        new OA\Parameter(ref: '#/components/parameters/RecipeTagLimit'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Lista pasujących publicznych tagów.',
            headers: [new OA\Header(header: 'Cache-Control', ref: '#/components/headers/CacheControlNoStore')],
            content: new OA\Schema(ref: '#/components/schemas/RecipeTagListResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/public',
    operationId: 'listPublicRecipes',
    summary: 'Publiczny katalog przepisów',
    description: 'Zwraca publicznie dostępne przepisy (użytkowników i systemowe) z wyszukiwaniem po tytule i tagach, filtrowaniem według kategorii, tagu, czasu przygotowania i potwierdzonej diety (status present według reguł #49), deterministycznym sortowaniem i paginacją po stronie backendu. Dostępny dla gości i zalogowanych użytkowników; niepoprawny token Bearer zwraca HTTP 401. Limit: 60 żądań na minutę (public-catalog).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeQuery'),
        new OA\Parameter(ref: '#/components/parameters/RecipeCategoryFilter'),
        new OA\Parameter(ref: '#/components/parameters/RecipeTagFilter'),
        new OA\Parameter(ref: '#/components/parameters/RecipeMaxPrepTimeFilter'),
        new OA\Parameter(ref: '#/components/parameters/PublicRecipeDietFilter'),
        new OA\Parameter(ref: '#/components/parameters/PublicRecipeSort'),
        new OA\Parameter(ref: '#/components/parameters/RecipeDirection'),
        new OA\Parameter(ref: '#/components/parameters/RecipePage'),
        new OA\Parameter(ref: '#/components/parameters/RecipePerPage'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Strona publicznych przepisów.',
            headers: [new OA\Header(header: 'Cache-Control', ref: '#/components/headers/CacheControlNoStore')],
            content: new OA\Schema(ref: '#/components/schemas/RecipeListResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes',
    operationId: 'listMyRecipes',
    summary: 'Lista własnych przepisów użytkownika',
    description: 'Zwraca wyłącznie przepisy należące do uwierzytelnionego użytkownika z obsługą wyszukiwania po nazwie i tagach, filtrowania, sortowania i paginacji po stronie backendu. Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeQuery'),
        new OA\Parameter(ref: '#/components/parameters/RecipeCategoryFilter'),
        new OA\Parameter(ref: '#/components/parameters/RecipeTagFilter'),
        new OA\Parameter(ref: '#/components/parameters/RecipeVisibilityFilter'),
        new OA\Parameter(ref: '#/components/parameters/RecipeMaxPrepTimeFilter'),
        new OA\Parameter(ref: '#/components/parameters/RecipeSort'),
        new OA\Parameter(ref: '#/components/parameters/RecipeDirection'),
        new OA\Parameter(ref: '#/components/parameters/RecipePage'),
        new OA\Parameter(ref: '#/components/parameters/RecipePerPage'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Strona własnych przepisów użytkownika.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeListResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Post(
    path: '/recipes',
    operationId: 'createRecipe',
    summary: 'Utworzenie własnego przepisu',
    description: 'Tworzy przepis wraz ze składnikami, krokami i tagami w jednej transakcji bazodanowej. Właściciel pochodzi wyłącznie z tokenu JWT; składniki są normalizowane przez RecipeIngredientNormalizer (#46). Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(ref: '#/components/schemas/CreateRecipeRequest')
    ),
    responses: [
        new OA\Response(
            response: 201,
            description: 'Utworzony przepis ze składnikami, krokami i tagami.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeDetailResponse')
        ),
        new OA\Response(response: 400, ref: '#/components/responses/BadRequest'),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/{recipe}',
    operationId: 'getRecipe',
    summary: 'Szczegóły przepisu',
    description: 'Zwraca pełne dane publicznego przepisu (także dla gości) albo własnego przepisu prywatnego. Cudzy lub niedostępny przepis prywatny zwraca HTTP 404. Niepoprawny token Bearer zwraca HTTP 401. Limit: 60 żądań na minutę (public-catalog).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Szczegóły przepisu.',
            headers: [new OA\Header(header: 'Cache-Control', ref: '#/components/headers/CacheControlNoStore')],
            content: new OA\Schema(ref: '#/components/schemas/RecipeDetailResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Patch(
    path: '/recipes/{recipe}',
    operationId: 'updateRecipe',
    summary: 'Częściowa aktualizacja własnego przepisu',
    description: 'Aktualizuje przekazane pola przepisu atomowo w transakcji. Cudzy przepis prywatny zwraca HTTP 404, cudzy przepis publiczny lub systemowy zwraca HTTP 403. Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(ref: '#/components/schemas/UpdateRecipeRequest')
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Zaktualizowane szczegóły przepisu.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeDetailResponse')
        ),
        new OA\Response(response: 400, ref: '#/components/responses/BadRequest'),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Delete(
    path: '/recipes/{recipe}',
    operationId: 'deleteRecipe',
    summary: 'Usunięcie własnego przepisu',
    description: 'Usuwa przepis wraz ze składnikami, krokami, powiązaniami tagów i zapisanym zdjęciem. Cudzy przepis prywatny zwraca HTTP 404, cudzy publiczny lub systemowy HTTP 403. Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Przepis został usunięty.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeActionSuccessResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/{recipe}/scaled',
    operationId: 'getScaledRecipe',
    summary: 'Skalowanie ilości składników przepisu',
    description: 'Zwraca proporcjonalnie przeskalowane ilości składników dla docelowej liczby porcji (1–100) z użyciem RecipeScaler (#46) bez modyfikowania zapisanego przepisu. Dostępny dla gości dla przepisów publicznych oraz dla właściciela przepisu prywatnego (w przeciwnym razie HTTP 404). Niepoprawny token Bearer zwraca HTTP 401. Limit: 60 żądań na minutę (public-catalog).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
        new OA\Parameter(ref: '#/components/parameters/RecipeTargetServings'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Przeskalowane ilości składników.',
            headers: [new OA\Header(header: 'Cache-Control', ref: '#/components/headers/CacheControlNoStore')],
            content: new OA\Schema(ref: '#/components/schemas/ScaledRecipeResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/{recipe}/nutrition',
    operationId: 'getRecipeNutrition',
    summary: 'Wartości odżywcze przepisu',
    description: 'Oblicza wartości dla całego przepisu, jednej porcji i docelowej liczby porcji. Braki danych są opisane w odpowiedzi 200. Dostępny dla gości dla przepisów publicznych oraz dla właściciela przepisu prywatnego (w przeciwnym razie HTTP 404). Niepoprawny token Bearer zwraca HTTP 401. Limit: 60 żądań na minutę (public-catalog).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
        new OA\Parameter(ref: '#/components/parameters/RecipeNutritionServings'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Obliczone wartości odżywcze wraz z informacją o ich kompletności.',
            headers: [new OA\Header(header: 'Cache-Control', ref: '#/components/headers/CacheControlNoStore')],
            content: new OA\Schema(ref: '#/components/schemas/RecipeNutritionResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/{recipe}/dietary-classification',
    operationId: 'getRecipeDietaryClassification',
    summary: 'Klasyfikacja dietetyczna przepisu',
    description: 'Zwraca ogólną klasyfikację przepisu dostępnego zgodnie z jego widocznością (także dla gości dla przepisów publicznych; cudzy prywatny zwraca HTTP 404). Niepoprawny token Bearer zwraca HTTP 401. Limit: 60 żądań na minutę (public-catalog).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    parameters: [new OA\Parameter(ref: '#/components/parameters/RecipeId')],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Klasyfikacja dietetyczna przepisu.',
            headers: [new OA\Header(header: 'Cache-Control', ref: '#/components/headers/CacheControlNoStore')],
            content: new OA\Schema(ref: '#/components/schemas/RecipeDietaryClassificationResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/{recipe}/compatibility',
    operationId: 'getRecipeCompatibility',
    summary: 'Zgodność przepisu z profilem',
    description: 'Ocenia zgodność dla bieżącego użytkownika JWT. Wynik opiera się na dostępnych danych i nie stanowi gwarancji bezpieczeństwa zdrowotnego. Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Recipes'],
    security: [new OA\Security\Requirement(scheme: 'bearerAuth')],
    parameters: [new OA\Parameter(ref: '#/components/parameters/RecipeId')],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Zgodność przepisu z profilem.',
            headers: [new OA\Header(header: 'Cache-Control', ref: '#/components/headers/CacheControlNoStore')],
            content: new OA\Schema(ref: '#/components/schemas/RecipeCompatibilityResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Get(
    path: '/recipes/{recipe}/image',
    operationId: 'getRecipeImage',
    summary: 'Pobranie zdjęcia przepisu',
    description: 'Zwraca binarny obraz przepisu (JPEG, PNG lub WebP) z nagłówkiem X-Content-Type-Options: nosniff. Zdjęcia przepisów publicznych są dostępne także bez tokenu (z obsługą ETag / 304 po autoryzacji), a prywatnych wyłącznie dla właściciela (dla pozostałych HTTP 404). Niepoprawny token Bearer zwraca HTTP 401.',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
        new OA\Security\Requirement,
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Binarna zawartość zdjęcia przepisu.',
            content: [
                new OA\MediaType(
                    mediaType: 'image/jpeg',
                    schema: new OA\Schema(type: 'string', format: 'binary')
                ),
                new OA\MediaType(
                    mediaType: 'image/png',
                    schema: new OA\Schema(type: 'string', format: 'binary')
                ),
                new OA\MediaType(
                    mediaType: 'image/webp',
                    schema: new OA\Schema(type: 'string', format: 'binary')
                ),
            ]
        ),
        new OA\Response(
            response: 304,
            description: 'Zdjęcie publicznego przepisu nie zmieniło się (zgodny nagłówek If-None-Match).'
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Post(
    path: '/recipes/{recipe}/image',
    operationId: 'uploadRecipeImage',
    summary: 'Przesłanie lub zastąpienie zdjęcia przepisu',
    description: 'Waliduje rzeczywistą zawartość pliku (JPEG, PNG lub WebP, maks. 5 MB, wymiary 100×100–4096×4096 px) i bezpiecznie zastępuje dotychczasowe zdjęcie bez utraty poprzedniego pliku w przypadku błędu. Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: [
            new OA\MediaType(
                mediaType: 'multipart/form-data',
                schema: new OA\Schema(
                    type: 'object',
                    required: ['image'],
                    properties: [
                        'image' => new OA\Schema(
                            type: 'string',
                            format: 'binary',
                            description: 'Plik obrazu JPEG, PNG lub WebP (maks. 5 MB, wymiary 100×100–4096×4096 px).'
                        ),
                    ]
                )
            ),
        ]
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Metadane zapisanego zdjęcia przepisu.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeImageResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
#[OA\Operation\Delete(
    path: '/recipes/{recipe}/image',
    operationId: 'deleteRecipeImage',
    summary: 'Usunięcie zdjęcia przepisu',
    description: 'Usuwa zdjęcie przepisu z bazy danych i magazynu plików (operacja idempotentna). Limit: 60 żądań na minutę (authenticated-api).',
    tags: ['Recipes'],
    security: [
        new OA\Security\Requirement(scheme: 'bearerAuth'),
    ],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/RecipeId'),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Zdjęcie zostało usunięte.',
            content: new OA\Schema(ref: '#/components/schemas/RecipeActionSuccessResponse')
        ),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
        new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
final class RecipeEndpoints {}
