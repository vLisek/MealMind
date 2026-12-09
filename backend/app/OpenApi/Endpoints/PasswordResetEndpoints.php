<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Post(
    path: '/auth/forgot-password',
    operationId: 'forgotPassword',
    summary: 'Żądanie resetowania hasła',
    description: 'Zleca asynchroniczne wysłanie wiadomości z linkiem do resetowania hasła. Zwraca identyczną odpowiedź dla istniejących i nieistniejących kont, aby zapobiec ujawnianiu informacji o zarejestrowanych użytkownikach. Odpowiedź HTTP 200 oznacza przyjęcie żądania, a nie potwierdzenie dostarczenia wiadomości. Token jest ważny przez 30 minut. Minimalny odstęp między generowaniem kolejnych tokenów wynosi 60 sekund. Limit: 3 żądania na godzinę na adres e-mail oraz 10 żądań na godzinę na IP.',
    tags: ['Password Reset'],
    security: [],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/ForgotPasswordRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Żądanie zostało przyjęte niezależnie od istnienia konta.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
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
    path: '/auth/reset-password',
    operationId: 'resetPassword',
    summary: 'Ustawienie nowego hasła',
    description: 'Zmienia hasło na podstawie jednorazowego tokena i powiązanego adresu e-mail. Token oraz adres e-mail są przekazywane w treści JSON, a nie w adresie endpointu. Poprawny reset unieważnia wszystkie dotychczasowe sesje użytkownika i oczekujące wyzwania 2FA, usuwa niepotwierdzoną konfigurację TOTP oraz zachowuje aktywną konfigurację TOTP i kody odzyskiwania. Wykorzystany token resetowania nie może zostać użyty ponownie. Operacja nie tworzy nowej sesji ani nie ustawia refresh cookie. Limit: 5 żądań na 15 minut na konto i IP.',
    tags: ['Password Reset'],
    security: [],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/ResetPasswordRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Hasło zostało zmienione, a dotychczasowe sesje unieważnione. Użytkownik musi zalogować się ponownie.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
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
            response: 422,
            description: 'Błąd walidacji żądania lub nieprawidłowy, wygasły albo wykorzystany token resetowania. Nieistniejące konto z poprawnymi danymi wejściowymi zwraca ten sam błąd invalid_reset_token.',
            content: new OA\Schema(
                oneOf: [
                    new OA\Schema(
                        ref: '#/components/schemas/ValidationError'
                    ),
                    new OA\Schema(
                        ref: '#/components/schemas/InvalidResetTokenError'
                    ),
                ]
            )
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
final class PasswordResetEndpoints {}
