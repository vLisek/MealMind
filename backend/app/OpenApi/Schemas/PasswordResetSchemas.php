<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'ForgotPasswordRequest',
    type: 'object',
    required: ['email'],
    properties: [
        'email' => new OA\Schema(
            type: 'string',
            format: 'email',
            maxLength: 255,
            description: 'Adres ASCII, normalizowany do małych liter i pozbawiany otaczających białych znaków.',
            example: 'user@example.com'
        ),
    ]
)]
#[OA\Schema(
    component: 'ResetPasswordRequest',
    type: 'object',
    required: [
        'email',
        'token',
        'password',
        'password_confirmation',
    ],
    properties: [
        'email' => new OA\Schema(
            type: 'string',
            format: 'email',
            maxLength: 255,
            description: 'Adres e-mail powiązany z tokenem resetowania hasła.',
            example: 'user@example.com'
        ),
        'token' => new OA\Schema(
            type: 'string',
            minLength: 64,
            maxLength: 64,
            pattern: '^[a-f0-9]{64}$',
            writeOnly: true,
            description: 'Jednorazowy token otrzymany w wiadomości e-mail. Ważny przez 30 minut.',
            example: '0000000000000000000000000000000000000000000000000000000000000000'
        ),
        'password' => new OA\Schema(
            type: 'string',
            format: 'password',
            minLength: 15,
            maxLength: 128,
            writeOnly: true,
            description: 'Nowe hasło. Nie może składać się wyłącznie z białych znaków.',
            example: 'MealMind-new-demo-2026!'
        ),
        'password_confirmation' => new OA\Schema(
            type: 'string',
            format: 'password',
            maxLength: 128,
            writeOnly: true,
            description: 'Musi być identyczne z wartością password.',
            example: 'MealMind-new-demo-2026!'
        ),
    ]
)]
#[OA\Schema(
    component: 'InvalidResetTokenError',
    type: 'object',
    required: ['error'],
    properties: [
        'error' => new OA\Schema(
            type: 'object',
            required: ['code', 'message'],
            properties: [
                'code' => new OA\Schema(
                    type: 'string',
                    const: 'invalid_reset_token'
                ),
                'message' => new OA\Schema(
                    type: 'string',
                    example: 'The password reset token is invalid or has expired.'
                ),
            ]
        ),
    ]
)]
final class PasswordResetSchemas {}
