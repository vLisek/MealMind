<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'CreateTaskRequest',
    type: 'object',
    required: ['message'],
    properties: [
        'message' => new OA\Schema(
            type: 'string',
            description: 'Niepusty tekst przekazywany do usługi Python.',
            minLength: 1,
            maxLength: 1000,
            example: 'Hello MealMind!'
        ),
    ]
)]
#[OA\Schema(
    component: 'TaskAcceptedResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['id', 'status'],
            properties: [
                'id' => new OA\Schema(
                    type: 'string',
                    format: 'uuid'
                ),
                'status' => new OA\Schema(
                    type: 'string',
                    const: 'queued'
                ),
            ]
        ),
    ],
    example: [
        'data' => [
            'id' => '019b0000-0000-7000-8000-000000000001',
            'status' => 'queued',
        ],
    ]
)]
#[OA\Schema(
    component: 'TaskRunResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: [
                'id',
                'status',
                'result',
                'error',
                'attempts',
                'created_at',
                'updated_at',
                'started_at',
                'finished_at',
            ],
            properties: [
                'id' => new OA\Schema(
                    type: 'string',
                    format: 'uuid'
                ),
                'status' => new OA\Schema(
                    type: 'string',
                    enum: [
                        'queued',
                        'running',
                        'succeeded',
                        'failed',
                    ]
                ),
                'result' => new OA\Schema(
                    type: ['object', 'null'],
                    description: 'Wynik zadania dostępny po jego pomyślnym zakończeniu.',
                    required: ['message'],
                    properties: [
                        'message' => new OA\Schema(
                            type: 'string'
                        ),
                    ]
                ),
                'error' => new OA\Schema(
                    type: ['object', 'null'],
                    description: 'Szczegóły błędu zadania po jego ostatecznym niepowodzeniu.',
                    required: ['code', 'message'],
                    properties: [
                        'code' => new OA\Schema(
                            type: 'string',
                            example: 'upstream_timeout'
                        ),
                        'message' => new OA\Schema(
                            type: 'string'
                        ),
                    ]
                ),
                'attempts' => new OA\Schema(
                    type: 'integer',
                    minimum: 0,
                    description: 'Liczba rozpoczętych prób wykonania zadania.'
                ),
                'created_at' => new OA\Schema(
                    type: ['string', 'null'],
                    format: 'date-time'
                ),
                'updated_at' => new OA\Schema(
                    type: ['string', 'null'],
                    format: 'date-time'
                ),
                'started_at' => new OA\Schema(
                    type: ['string', 'null'],
                    format: 'date-time'
                ),
                'finished_at' => new OA\Schema(
                    type: ['string', 'null'],
                    format: 'date-time'
                ),
            ]
        ),
    ],
    example: [
        'data' => [
            'id' => '019b0000-0000-7000-8000-000000000001',
            'status' => 'succeeded',
            'result' => [
                'message' => 'Hello MealMind!',
            ],
            'error' => null,
            'attempts' => 1,
            'created_at' => '2026-12-08T12:00:00.000000Z',
            'updated_at' => '2026-12-08T12:00:02.000000Z',
            'started_at' => '2026-12-08T12:00:01.000000Z',
            'finished_at' => '2026-12-08T12:00:02.000000Z',
        ],
    ]
)]
final class TaskSchemas {}
