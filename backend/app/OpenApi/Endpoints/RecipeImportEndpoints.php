<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Get(
    path: '/themealdb/meals',
    operationId: 'searchThemealdbMeals',
    summary: 'Wyszukiwanie przepisów w TheMealDB (#52)',
    description: 'Wyszukuje po nazwie w zewnętrznym źródle i dodaje identyfikatory lokalnego przepisu katalogowego oraz kopii wywołującego. Wyniki źródła są buforowane przez 10 minut. Limit: 30 żądań na minutę na użytkownika.',
    tags: ['Recipes'],
    security: [new OA\Security\Requirement(scheme: 'bearerAuth')],
    parameters: [
        new OA\Parameter(
            name: 'q',
            in: 'query',
            required: true,
            description: 'Fragment angielskiej nazwy przepisu.',
            schema: new OA\Schema(type: 'string', minLength: 2, maxLength: 100),
            example: 'chicken'
        ),
    ],
    responses: [
        new OA\Response(response: 200, description: 'Pasujące przepisy.', content: new OA\Schema(ref: '#/components/schemas/ThemealdbSearchResponse')),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
        new OA\Response(response: 502, description: '`upstream_error` – TheMealDB zwróciło błąd lub niepoprawne dane.', content: new OA\Schema(ref: '#/components/schemas/ApiError')),
        new OA\Response(response: 503, description: '`upstream_unavailable` – brak połączenia albo limit po stronie źródła.', content: new OA\Schema(ref: '#/components/schemas/ApiError')),
        new OA\Response(response: 504, description: '`upstream_timeout` – przekroczony czas oczekiwania.', content: new OA\Schema(ref: '#/components/schemas/ApiError')),
    ]
)]
#[OA\Operation\Post(
    path: '/recipe-imports',
    operationId: 'importThemealdbRecipe',
    summary: 'Import przepisu TheMealDB do własnej książki kucharskiej (#52)',
    description: 'Gdy wywołujący ma już kopię, zwraca ją z kodem 200 i niczego nie nadpisuje. W przeciwnym razie tworzy zadanie, którego stan zwraca GET /tasks/{task}: wynik to {recipe_id, already_exists}, a kody błędów to not_found, invalid_source_data, upstream_timeout, upstream_unavailable, upstream_error i internal_error. Powtórne żądanie w trakcie zadania zwraca to samo zadanie. Limit: 10 żądań na minutę na użytkownika.',
    tags: ['Recipes'],
    security: [new OA\Security\Requirement(scheme: 'bearerAuth')],
    requestBody: new OA\RequestBody(required: true, content: new OA\Schema(ref: '#/components/schemas/RecipeImportRequest')),
    responses: [
        new OA\Response(response: 200, description: 'Kopia już istnieje.', content: new OA\Schema(ref: '#/components/schemas/RecipeImportExistingResponse')),
        new OA\Response(response: 202, description: 'Zadanie przyjęte.', content: new OA\Schema(ref: '#/components/schemas/RecipeImportAcceptedResponse')),
        new OA\Response(response: 400, ref: '#/components/responses/BadRequest'),
        new OA\Response(response: 401, ref: '#/components/responses/Unauthorized'),
        new OA\Response(response: 422, ref: '#/components/responses/UnprocessableEntity'),
        new OA\Response(response: 429, ref: '#/components/responses/TooManyRequests'),
        new OA\Response(response: 500, ref: '#/components/responses/InternalServerError'),
    ]
)]
final class RecipeImportEndpoints {}
