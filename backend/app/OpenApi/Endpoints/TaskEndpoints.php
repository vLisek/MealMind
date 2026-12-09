<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Post(
    path: '/tasks',
    operationId: 'createTask',
    summary: 'Utworzenie zadania asynchronicznego',
    description: 'Dodaje demonstracyjne zadanie echo do kolejki. Właścicielem zadania jest uwierzytelniony użytkownik. Limit: 10 żądań na minutę na użytkownika przy domyślnej konfiguracji.',
    tags: ['Tasks'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/CreateTaskRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 202,
            description: 'Zadanie zostało przyjęte do kolejki. Odpowiedź nie oznacza zakończenia jego wykonania.',
            content: new OA\Schema(
                ref: '#/components/schemas/TaskAcceptedResponse'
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
    path: '/tasks/{task}',
    operationId: 'getTask',
    summary: 'Pobranie statusu zadania',
    description: 'Zwraca aktualny stan, wynik lub szczegóły błędu zadania należącego do uwierzytelnionego użytkownika. Nieistniejące zadanie oraz zadanie innego użytkownika zwracają identyczny błąd 404. Limit: 60 żądań na minutę w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Tasks'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    parameters: [
        new OA\Parameter(
            name: 'task',
            in: 'path',
            required: true,
            description: 'Identyfikator UUID zadania.',
            schema: new OA\Schema(
                type: 'string',
                format: 'uuid'
            ),
            example: '019b0000-0000-7000-8000-000000000001'
        ),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Aktualny stan zadania.',
            content: new OA\Schema(
                ref: '#/components/schemas/TaskRunResponse'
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
final class TaskEndpoints {}
