<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'CurrentPassword',
    type: 'string',
    format: 'password',
    minLength: 1,
    maxLength: 128,
    writeOnly: true,
    description: 'Aktualne hasło użytkownika.',
    example: 'MealMind-demo-2026!'
)]
#[OA\Schema(
    component: 'TotpCode',
    type: 'string',
    minLength: 6,
    maxLength: 6,
    pattern: '^[0-9]{6}$',
    writeOnly: true,
    description: 'Sześciocyfrowy kod TOTP przekazywany jako ciąg znaków.',
    example: '012345'
)]
#[OA\Schema(
    component: 'SecondFactorInput',
    type: 'object',
    description: 'Należy przekazać dokładnie jedno pole: code lub recovery_code. Drugie pole należy pominąć.',
    properties: [
        'code' => new OA\Schema(
            ref: '#/components/schemas/TotpCode'
        ),
        'recovery_code' => new OA\Schema(
            type: 'string',
            minLength: 1,
            maxLength: 64,
            writeOnly: true,
            description: 'Jednorazowy kod odzyskiwania. Wielkość liter, myślniki oraz spacje ASCII nie mają znaczenia.',
            example: 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA'
        ),
    ],
    oneOf: [
        new OA\Schema(
            required: ['code']
        ),
        new OA\Schema(
            required: ['recovery_code']
        ),
    ]
)]
#[OA\Schema(
    component: 'TwoFactorSetupRequest',
    type: 'object',
    required: ['current_password'],
    properties: [
        'current_password' => new OA\Schema(
            ref: '#/components/schemas/CurrentPassword'
        ),
    ]
)]
#[OA\Schema(
    component: 'TwoFactorConfirmRequest',
    type: 'object',
    required: ['code'],
    properties: [
        'code' => new OA\Schema(
            ref: '#/components/schemas/TotpCode'
        ),
    ]
)]
#[OA\Schema(
    component: 'TwoFactorReauthenticateRequest',
    type: 'object',
    allOf: [
        new OA\Schema(
            ref: '#/components/schemas/SecondFactorInput'
        ),
        new OA\Schema(
            type: 'object',
            required: ['current_password'],
            properties: [
                'current_password' => new OA\Schema(
                    ref: '#/components/schemas/CurrentPassword'
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'TwoFactorVerifyRequest',
    type: 'object',
    allOf: [
        new OA\Schema(
            ref: '#/components/schemas/SecondFactorInput'
        ),
        new OA\Schema(
            type: 'object',
            required: ['challenge_token'],
            properties: [
                'challenge_token' => new OA\Schema(
                    type: 'string',
                    minLength: 1,
                    maxLength: 255,
                    writeOnly: true,
                    description: 'Token otrzymany podczas pierwszego etapu logowania. Prawidłowy token ma 43 znaki Base64URL.',
                    example: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'TwoFactorSetupResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: [
                'secret',
                'otpauth_uri',
                'expires_at',
            ],
            properties: [
                'secret' => new OA\Schema(
                    type: 'string',
                    minLength: 32,
                    maxLength: 32,
                    pattern: '^[A-Z2-7]{32}$',
                    description: 'Poufny sekret TOTP zakodowany w Base32.',
                    example: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA'
                ),
                'otpauth_uri' => new OA\Schema(
                    type: 'string',
                    format: 'uri',
                    description: 'Poufny URI służący do konfiguracji aplikacji uwierzytelniającej. Kod QR należy generować lokalnie, bez przekazywania sekretu do zewnętrznych usług.',
                    example: 'otpauth://totp/MealMind:user%40example.com?secret=AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA&issuer=MealMind'
                ),
                'expires_at' => new OA\Schema(
                    type: 'string',
                    format: 'date-time',
                    description: 'Termin wygaśnięcia niepotwierdzonej konfiguracji TOTP w UTC.',
                    example: '2026-12-09T12:10:00Z'
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecoveryCodesResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['recovery_codes'],
            properties: [
                'recovery_codes' => new OA\Schema(
                    type: 'array',
                    minItems: 10,
                    maxItems: 10,
                    uniqueItems: true,
                    description: 'Dziesięć jednorazowych kodów odzyskiwania zwracanych wyłącznie podczas ich generowania.',
                    items: new OA\Schema(
                        type: 'string',
                        pattern: '^(?:[A-Z2-7]{5}-){4}[A-Z2-7]{6}$'
                    ),
                    example: [
                        'AAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'BAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'CAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'DAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'EAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'FAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'GAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'HAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'IAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                        'JAAAA-AAAAA-AAAAA-AAAAA-AAAAAA',
                    ]
                ),
            ]
        ),
    ]
)]
final class TwoFactorSchemas {}
