<?php

namespace App\OpenApi\Responses;

use OpenApi\Spec as OA;

#[OA\Response(
    component: 'BadRequest',
    description: 'Nieprawidłowe żądanie, np. niepoprawna składnia JSON.',
    content: new OA\Schema(
        ref: '#/components/schemas/ApiError'
    )
)]
#[OA\Response(
    component: 'Unauthorized',
    description: 'Brak wymaganego uwierzytelnienia, nieprawidłowy token dostępowy lub nieważna sesja.',
    headers: [
        new OA\Header(
            header: 'WWW-Authenticate',
            ref: '#/components/headers/WwwAuthenticate'
        ),
        new OA\Header(
            header: 'Cache-Control',
            ref: '#/components/headers/CacheControlNoStore'
        ),
    ],
    content: new OA\Schema(
        ref: '#/components/schemas/ApiError'
    )
)]
#[OA\Response(
    component: 'Forbidden',
    description: 'Odmowa dostępu lub niespełnienie wymagań bezpieczeństwa żądania.',
    content: new OA\Schema(
        ref: '#/components/schemas/ApiError'
    )
)]
#[OA\Response(
    component: 'NotFound',
    description: 'Zasób nie istnieje lub nie jest dostępny dla użytkownika.',
    content: new OA\Schema(
        ref: '#/components/schemas/ApiError'
    )
)]
#[OA\Response(
    component: 'Conflict',
    description: 'Operacja jest niedozwolona ze względu na aktualny stan zasobu.',
    content: new OA\Schema(
        ref: '#/components/schemas/ApiError'
    )
)]
#[OA\Response(
    component: 'UnprocessableEntity',
    description: 'Dane żądania nie spełniają wymagań walidacyjnych.',
    content: new OA\Schema(
        ref: '#/components/schemas/ValidationError'
    )
)]
#[OA\Response(
    component: 'TooManyRequests',
    description: 'Przekroczono dopuszczalny limit żądań.',
    headers: [
        new OA\Header(
            header: 'Retry-After',
            ref: '#/components/headers/RetryAfter'
        ),
        new OA\Header(
            header: 'Cache-Control',
            ref: '#/components/headers/CacheControlNoStore'
        ),
    ],
    content: new OA\Schema(
        ref: '#/components/schemas/ApiError'
    )
)]
#[OA\Response(
    component: 'InternalServerError',
    description: 'Nieoczekiwany błąd wewnętrzny serwera.',
    content: new OA\Schema(
        ref: '#/components/schemas/ApiError'
    )
)]
#[OA\Response(
    component: 'CsrfFailed',
    description: 'Nieprawidłowy Origin, nagłówek X-MealMind-CSRF lub Content-Type.',
    headers: [
        new OA\Header(
            header: 'Cache-Control',
            ref: '#/components/headers/CacheControlNoStore'
        ),
    ],
    content: new OA\MediaType(
        mediaType: 'application/json',
        schema: new OA\Schema(
            ref: '#/components/schemas/ApiError'
        ),
        example: [
            'error' => [
                'code' => 'csrf_failed',
                'message' => 'CSRF validation failed.',
            ],
        ]
    )
)]
final class CommonResponses {}
