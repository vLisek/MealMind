<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Get(
    path: '/health',
    operationId: 'getHealth',
    summary: 'Sprawdzenie dostępności backendu',
    description: 'Zwraca podstawową informację o dostępności aplikacji Laravel. Nie sprawdza stanu wszystkich usług zależnych.',
    tags: ['System'],
    security: [],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Backend jest dostępny.',
            content: new OA\Schema(
                type: 'object',
                required: ['status'],
                properties: [
                    'status' => new OA\Schema(
                        type: 'string',
                        const: 'ok'
                    ),
                ],
                example: ['status' => 'ok']
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
#[OA\Operation\Get(
    path: '/status',
    operationId: 'getStatus',
    summary: 'Sprawdzenie komunikacji z API',
    description: 'Endpoint demonstracyjny służący do weryfikacji komunikacji frontend–backend, formatu odpowiedzi JSON oraz konfiguracji CORS.',
    tags: ['System'],
    security: [],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Komunikacja z API działa poprawnie.',
            content: new OA\Schema(
                type: 'object',
                required: ['data'],
                properties: [
                    'data' => new OA\Schema(
                        type: 'object',
                        required: ['status'],
                        properties: [
                            'status' => new OA\Schema(
                                type: 'string',
                                const: 'ok'
                            ),
                        ]
                    ),
                ],
                example: [
                    'data' => ['status' => 'ok'],
                ]
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
final class SystemEndpoints {}
