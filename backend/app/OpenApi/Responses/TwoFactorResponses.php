<?php

namespace App\OpenApi\Responses;

use OpenApi\Spec as OA;

#[OA\Response(
    component: 'TwoFactorManagementUnauthorized',
    description: 'Brak uwierzytelnienia, nieprawidłowy lub wygasły JWT, nieaktywna sesja, nieprawidłowe aktualne hasło albo nieprawidłowy kod drugiego składnika. Nagłówek WWW-Authenticate występuje wyłącznie w przypadku błędu uwierzytelniania JWT lub sesji.',
    headers: [
        new OA\Header(
            header: 'Cache-Control',
            ref: '#/components/headers/CacheControlNoStore'
        ),
        new OA\Header(
            header: 'WWW-Authenticate',
            description: 'Nagłówek nie występuje przy błędach invalid_credentials oraz invalid_two_factor_code.',
            schema: new OA\Schema(
                type: 'string',
                enum: [
                    'Bearer',
                    'Bearer error="invalid_token"',
                ]
            )
        ),
    ],
    content: new OA\Schema(
        type: 'object',
        required: ['error'],
        properties: [
            'error' => new OA\Schema(
                type: 'object',
                required: ['code', 'message'],
                properties: [
                    'code' => new OA\Schema(
                        type: 'string',
                        enum: [
                            'unauthenticated',
                            'invalid_token',
                            'token_expired',
                            'session_expired',
                            'session_revoked',
                            'invalid_credentials',
                            'invalid_two_factor_code',
                        ],
                        example: 'invalid_credentials'
                    ),
                    'message' => new OA\Schema(
                        type: 'string',
                        example: 'The provided credentials are invalid.'
                    ),
                ]
            ),
        ]
    )
)]
#[OA\Response(
    component: 'TwoFactorStateConflict',
    description: 'Operacja jest niedozwolona ze względu na aktualny stan konfiguracji TOTP.',
    headers: [
        new OA\Header(
            header: 'Cache-Control',
            ref: '#/components/headers/CacheControlNoStore'
        ),
    ],
    content: new OA\Schema(
        type: 'object',
        required: ['error'],
        properties: [
            'error' => new OA\Schema(
                type: 'object',
                required: ['code', 'message'],
                properties: [
                    'code' => new OA\Schema(
                        type: 'string',
                        enum: [
                            'two_factor_already_enabled',
                            'two_factor_not_enabled',
                            'two_factor_setup_expired',
                        ],
                        example: 'two_factor_already_enabled'
                    ),
                    'message' => new OA\Schema(
                        type: 'string',
                        example: 'Two-factor authentication is already enabled.'
                    ),
                ]
            ),
        ]
    )
)]
#[OA\Response(
    component: 'TwoFactorVerificationUnauthorized',
    description: 'Nieprawidłowy, wykorzystany lub wygasły challenge, przekroczony limit prób challenge albo nieprawidłowy kod drugiego składnika. Odpowiedź nie zawiera nagłówka WWW-Authenticate.',
    headers: [
        new OA\Header(
            header: 'Cache-Control',
            ref: '#/components/headers/CacheControlNoStore'
        ),
    ],
    content: new OA\Schema(
        type: 'object',
        required: ['error'],
        properties: [
            'error' => new OA\Schema(
                type: 'object',
                required: ['code', 'message'],
                properties: [
                    'code' => new OA\Schema(
                        type: 'string',
                        enum: [
                            'invalid_challenge',
                            'challenge_expired',
                            'invalid_two_factor_code',
                        ],
                        example: 'invalid_challenge'
                    ),
                    'message' => new OA\Schema(
                        type: 'string',
                        example: 'The two-factor challenge is invalid.'
                    ),
                ]
            ),
        ]
    )
)]
final class TwoFactorResponses {}
