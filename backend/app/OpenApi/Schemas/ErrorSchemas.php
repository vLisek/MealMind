<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'ApiError',
    type: 'object',
    required: ['error'],
    properties: [
        'error' => new OA\Schema(
            type: 'object',
            required: ['code', 'message'],
            properties: [
                'code' => new OA\Schema(
                    type: 'string',
                    description: 'Kod błędu przeznaczony do obsługi programistycznej.',
                    example: 'not_found'
                ),
                'message' => new OA\Schema(
                    type: 'string',
                    description: 'Techniczny komunikat błędu.',
                    example: 'The requested resource was not found.'
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'ValidationError',
    type: 'object',
    required: ['error'],
    properties: [
        'error' => new OA\Schema(
            type: 'object',
            required: ['code', 'message', 'details'],
            properties: [
                'code' => new OA\Schema(
                    type: 'string',
                    const: 'validation_failed'
                ),
                'message' => new OA\Schema(
                    type: 'string',
                    example: 'The email field is required.'
                ),
                'details' => new OA\Schema(
                    type: 'object',
                    description: 'Mapa nazw pól i przypisanych im komunikatów walidacyjnych.',
                    additionalProperties: new OA\Schema(
                        type: 'array',
                        items: new OA\Schema(type: 'string')
                    ),
                    example: [
                        'email' => [
                            'The email field is required.',
                        ],
                    ]
                ),
            ]
        ),
    ]
)]
final class ErrorSchemas {}
