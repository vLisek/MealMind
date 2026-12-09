<?php

namespace App\OpenApi\Headers;

use OpenApi\Spec as OA;

#[OA\Header(
    component: 'CacheControlNoStore',
    description: 'Nagłówek zawierający dyrektywę no-store, zabraniającą przechowywania odpowiedzi w pamięci podręcznej.',
    schema: new OA\Schema(
        type: 'string',
        pattern: '(^|,\s*)no-store(\s*,|$)',
        example: 'no-store, private'
    )
)]
#[OA\Header(
    component: 'WwwAuthenticate',
    description: 'Informacja o wymaganym uwierzytelnieniu Bearer lub nieprawidłowym tokenie dostępowym.',
    schema: new OA\Schema(
        type: 'string',
        enum: [
            'Bearer',
            'Bearer error="invalid_token"',
        ]
    )
)]
#[OA\Header(
    component: 'RetryAfter',
    description: 'Liczba sekund do ponowienia żądania.',
    schema: new OA\Schema(
        type: 'integer',
        minimum: 0,
        example: 60
    )
)]
#[OA\Header(
    component: 'SetRefreshCookie',
    description: 'Ustawienie, rotacja lub usunięcie ciasteczka mealmind_refresh. Ciasteczko jest zarządzane przez przeglądarkę i ma atrybut HttpOnly.',
    schema: new OA\Schema(type: 'string')
)]
final class CommonHeaders {}
