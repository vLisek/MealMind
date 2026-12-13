<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Get(
    path: '/profile',
    operationId: 'getProfile',
    summary: 'Pobranie własnego profilu użytkownika',
    description: 'Zwraca bezpieczną reprezentację uwierzytelnionego użytkownika oraz jego profil preferencji i celów żywieniowych (bez user_id). Limit: 60 żądań na minutę na użytkownika w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Profile'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Aktualne dane użytkownika i jego profilu.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/ProfileResponse'
            )
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/Unauthorized'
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
#[OA\Operation\Patch(
    path: '/profile',
    operationId: 'updateProfile',
    summary: 'Częściowa aktualizacja własnego profilu i preferencji',
    description: 'Aktualizuje wyłącznie przekazane pola własnego konta (name) i profilu żywieniowego w jednej transakcji bez unieważniania bieżącej sesji. Pominięte pola pozostają bez zmian, null czyści pola nullable, [] czyści kolekcje, a {} nie wprowadza zmian. Przesłanie nieznanych lub niedozwolonych pól (np. role, user_id, email, password, auth_version) zwraca HTTP 422 validation_failed. Limit: 60 żądań na minutę na użytkownika w ramach współdzielonego limitu authenticated-api przy domyślnej konfiguracji.',
    tags: ['Profile'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/UpdateProfileRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Zaktualizowane dane użytkownika i profilu.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/ProfileResponse'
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
final class ProfileEndpoints {}
