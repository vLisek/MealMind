<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'AuthUser',
    type: 'object',
    required: ['id', 'name', 'email', 'role', 'two_factor_enabled'],
    properties: [
        'id' => new OA\Schema(
            type: 'integer',
            format: 'int64',
            minimum: 1,
            example: 1
        ),
        'name' => new OA\Schema(
            type: 'string',
            example: 'Jan Kowalski'
        ),
        'email' => new OA\Schema(
            type: 'string',
            format: 'email',
            example: 'user@example.com'
        ),
        'role' => new OA\Schema(
            type: 'string',
            enum: ['user', 'admin'],
            example: 'user'
        ),
        'two_factor_enabled' => new OA\Schema(
            type: 'boolean',
            description: 'Informuje, czy użytkownik posiada potwierdzoną konfigurację TOTP.',
            example: false
        ),
    ]
)]
#[OA\Schema(
    component: 'RegisterRequest',
    type: 'object',
    required: [
        'name',
        'email',
        'password',
        'password_confirmation',
    ],
    description: 'Pola role, auth_version, email_verified_at oraz remember_token nie mogą być przekazywane w żądaniu.',
    properties: [
        'name' => new OA\Schema(
            type: 'string',
            minLength: 1,
            maxLength: 255,
            pattern: '^[^\x00-\x1F\x7F]+$',
            example: 'Jan Kowalski'
        ),
        'email' => new OA\Schema(
            type: 'string',
            format: 'email',
            maxLength: 255,
            description: 'Adres ASCII, normalizowany do małych liter i pozbawiany otaczających białych znaków.',
            example: 'user@example.com'
        ),
        'password' => new OA\Schema(
            type: 'string',
            format: 'password',
            minLength: 15,
            maxLength: 128,
            writeOnly: true,
            description: 'Hasło nie może składać się wyłącznie z białych znaków.',
            example: 'MealMind-demo-2026!'
        ),
        'password_confirmation' => new OA\Schema(
            type: 'string',
            format: 'password',
            maxLength: 128,
            writeOnly: true,
            description: 'Musi być identyczne z wartością password.',
            example: 'MealMind-demo-2026!'
        ),
    ],
    not: new OA\Schema(
        anyOf: [
            new OA\Schema(required: ['role']),
            new OA\Schema(required: ['auth_version']),
            new OA\Schema(required: ['email_verified_at']),
            new OA\Schema(required: ['remember_token']),
        ]
    )
)]
#[OA\Schema(
    component: 'LoginRequest',
    type: 'object',
    required: ['email', 'password'],
    properties: [
        'email' => new OA\Schema(
            type: 'string',
            format: 'email',
            maxLength: 255,
            example: 'user@example.com'
        ),
        'password' => new OA\Schema(
            type: 'string',
            format: 'password',
            minLength: 1,
            maxLength: 128,
            writeOnly: true,
            example: 'MealMind-demo-2026!'
        ),
    ]
)]
#[OA\Schema(
    component: 'AuthUserResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['user'],
            properties: [
                'user' => new OA\Schema(
                    ref: '#/components/schemas/AuthUser'
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'AccessTokenData',
    type: 'object',
    required: [
        'access_token',
        'token_type',
        'expires_in',
        'session_expires_at',
    ],
    properties: [
        'access_token' => new OA\Schema(
            type: 'string',
            description: 'Podpisany token dostępowy JWT (HS256). Przechowywany w pamięci aplikacji, nie w localStorage ani sessionStorage.'
        ),
        'token_type' => new OA\Schema(
            type: 'string',
            const: 'Bearer'
        ),
        'expires_in' => new OA\Schema(
            type: 'integer',
            minimum: 1,
            maximum: 900,
            description: 'Pozostały czas ważności tokena dostępowego w sekundach.',
            example: 900
        ),
        'session_expires_at' => new OA\Schema(
            type: 'string',
            format: 'date-time',
            description: 'Bezwzględny termin wygaśnięcia sesji w UTC. Odświeżanie tokena nie przedłuża sesji.',
            example: '2026-12-16T12:00:00Z'
        ),
    ]
)]
#[OA\Schema(
    component: 'LoginSessionResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            allOf: [
                new OA\Schema(
                    ref: '#/components/schemas/AccessTokenData'
                ),
                new OA\Schema(
                    type: 'object',
                    required: ['two_factor_required', 'user'],
                    properties: [
                        'two_factor_required' => new OA\Schema(
                            type: 'boolean',
                            const: false
                        ),
                        'user' => new OA\Schema(
                            ref: '#/components/schemas/AuthUser'
                        ),
                    ]
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'TwoFactorChallengeResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: [
                'two_factor_required',
                'challenge_token',
                'expires_in',
            ],
            properties: [
                'two_factor_required' => new OA\Schema(
                    type: 'boolean',
                    const: true
                ),
                'challenge_token' => new OA\Schema(
                    type: 'string',
                    minLength: 43,
                    maxLength: 43,
                    pattern: '^[A-Za-z0-9_-]{43}$',
                    description: 'Tymczasowy token drugiego etapu logowania. Nie jest tokenem dostępowym JWT.'
                ),
                'expires_in' => new OA\Schema(
                    type: 'integer',
                    const: 300,
                    description: 'Czas ważności challenge w sekundach.'
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RefreshResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            ref: '#/components/schemas/AccessTokenData'
        ),
    ]
)]
#[OA\Schema(
    component: 'SuccessResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['success'],
            properties: [
                'success' => new OA\Schema(
                    type: 'boolean',
                    const: true
                ),
            ]
        ),
    ]
)]
final class AuthSchemas {}
