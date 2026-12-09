<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Post(
    path: '/auth/register',
    operationId: 'register',
    summary: 'Rejestracja użytkownika',
    description: 'Tworzy konto użytkownika z rolą user oraz powiązany profil. Nie tworzy sesji uwierzytelniania i nie ustawia refresh cookie. Limit: 5 żądań na 15 minut na adres IP.',
    tags: ['Authentication'],
    security: [],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/RegisterRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 201,
            description: 'Konto i profil zostały utworzone.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/AuthUserResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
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
#[OA\Operation\Post(
    path: '/auth/login',
    operationId: 'login',
    summary: 'Logowanie użytkownika',
    description: 'Weryfikuje adres e-mail i hasło. Bez aktywnego TOTP tworzy sesję i wydaje JWT oraz refresh cookie. Przy aktywnym TOTP zwraca wyłącznie challenge wymagający weryfikacji przez POST /auth/2fa/verify. Limit: 5 żądań na minutę na konto i IP oraz 30 żądań na minutę na IP.',
    tags: ['Authentication'],
    security: [],
    parameters: [
        new OA\Parameter(
            ref: '#/components/parameters/AuthCsrfHeader'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/LoginRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Uwierzytelnienie zakończone lub wymagany drugi etap TOTP. Refresh cookie jest ustawiane wyłącznie po pełnym uwierzytelnieniu.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
                new OA\Header(
                    header: 'Set-Cookie',
                    ref: '#/components/headers/SetRefreshCookie'
                ),
            ],
            content: new OA\Schema(
                oneOf: [
                    new OA\Schema(
                        ref: '#/components/schemas/LoginSessionResponse'
                    ),
                    new OA\Schema(
                        ref: '#/components/schemas/TwoFactorChallengeResponse'
                    ),
                ]
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            description: 'Nieprawidłowe dane uwierzytelniające.',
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
                        'code' => 'invalid_credentials',
                        'message' => 'The provided credentials are invalid.',
                    ],
                ]
            )
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/CsrfFailed'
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
#[OA\Operation\Post(
    path: '/auth/refresh',
    operationId: 'refreshSession',
    summary: 'Odświeżenie sesji',
    description: 'Wydaje nowy token dostępowy JWT i rotuje refresh token przekazywany przez ciasteczko HttpOnly. Nie przedłuża bezwzględnego czasu ważności sesji. Ponowne użycie wykorzystanego refresh tokena unieważnia całą sesję. Żądania odświeżania należy wykonywać sekwencyjnie. Limit: 30 żądań na minutę na sesję, a dla nierozpoznanej sesji na IP.',
    tags: ['Authentication'],
    security: [
        new OA\Security\Requirement(
            scheme: 'refreshCookie'
        ),
    ],
    parameters: [
        new OA\Parameter(
            ref: '#/components/parameters/AuthCsrfHeader'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: false,
        description: 'Nie wymaga danych w treści żądania. W Swagger UI należy przesłać pusty obiekt JSON {}.',
        content: new OA\Schema(
            type: 'object'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Wydano nowy JWT oraz nowe refresh cookie.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
                new OA\Header(
                    header: 'Set-Cookie',
                    ref: '#/components/headers/SetRefreshCookie'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/RefreshResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            description: 'Nieprawidłowy lub ponownie wykorzystany refresh token, wygasła albo unieważniona sesja. Możliwe kody: invalid_refresh_token, refresh_token_reused, session_expired, session_revoked. Ciasteczko zostaje usunięte.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
                new OA\Header(
                    header: 'Set-Cookie',
                    ref: '#/components/headers/SetRefreshCookie'
                ),
            ],
            content: new OA\MediaType(
                mediaType: 'application/json',
                schema: new OA\Schema(
                    ref: '#/components/schemas/ApiError'
                ),
                example: [
                    'error' => [
                        'code' => 'invalid_refresh_token',
                        'message' => 'The refresh token is invalid.',
                    ],
                ]
            )
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/CsrfFailed'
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
#[OA\Operation\Post(
    path: '/auth/logout',
    operationId: 'logout',
    summary: 'Wylogowanie użytkownika',
    description: 'Unieważnia sesję identyfikowaną przez refresh cookie i usuwa ciasteczko. Operacja jest idempotentna: brak ciasteczka, nieprawidłowy token lub wcześniej unieważniona sesja nie powodują błędu uwierzytelniania. Limit: 30 żądań na minutę na IP.',
    tags: ['Authentication'],
    security: [],
    parameters: [
        new OA\Parameter(
            ref: '#/components/parameters/AuthCsrfHeader'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: false,
        description: 'Nie wymaga danych w treści żądania. W Swagger UI należy przesłać pusty obiekt JSON {}.',
        content: new OA\Schema(
            type: 'object'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Wylogowanie zakończone. Refresh cookie zostaje usunięte.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
                new OA\Header(
                    header: 'Set-Cookie',
                    ref: '#/components/headers/SetRefreshCookie'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/SuccessResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 403,
            ref: '#/components/responses/CsrfFailed'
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
#[OA\Operation\Get(
    path: '/auth/me',
    operationId: 'getCurrentUser',
    summary: 'Pobranie aktualnego użytkownika',
    description: 'Zwraca podstawowe dane uwierzytelnionego użytkownika, jego rolę oraz informację o aktywnym TOTP. Wymaga ważnego JWT i aktywnej sesji. Limit: 60 żądań na minutę na użytkownika w ramach współdzielonego limitu authenticated-api.',
    tags: ['Authentication'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    responses: [
        new OA\Response(
            response: 200,
            description: 'Dane aktualnego użytkownika.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/AuthUserResponse'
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
            response: 429,
            ref: '#/components/responses/TooManyRequests'
        ),
        new OA\Response(
            response: 500,
            ref: '#/components/responses/InternalServerError'
        ),
    ]
)]
final class AuthEndpoints {}
