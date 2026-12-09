<?php

namespace App\OpenApi\Endpoints;

use OpenApi\Spec as OA;

#[OA\Operation\Post(
    path: '/auth/2fa/setup',
    operationId: 'setupTwoFactor',
    summary: 'Rozpoczęcie konfiguracji TOTP',
    description: 'Wymaga aktywnej sesji i aktualnego hasła. Generuje nowy sekret TOTP oraz URI konfiguracji aplikacji uwierzytelniającej. Konfiguracja pozostaje nieaktywna do momentu potwierdzenia i wygasa po 10 minutach. Ponowne rozpoczęcie konfiguracji zastępuje poprzedni niepotwierdzony sekret. Limit: 5 żądań na minutę na użytkownika, współdzielony przez operacje zarządzania 2FA.',
    tags: ['Two-Factor Authentication'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/TwoFactorSetupRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Utworzono niepotwierdzoną konfigurację TOTP. Sekret i URI są poufne.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/TwoFactorSetupResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/TwoFactorManagementUnauthorized'
        ),
        new OA\Response(
            response: 409,
            ref: '#/components/responses/TwoFactorStateConflict'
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
    path: '/auth/2fa/confirm',
    operationId: 'confirmTwoFactor',
    summary: 'Potwierdzenie i aktywacja TOTP',
    description: 'Potwierdza nieprzeterminowaną konfigurację za pomocą sześciocyfrowego kodu TOTP. Aktywuje uwierzytelnianie dwuskładnikowe, generuje 10 jednorazowych kodów odzyskiwania i unieważnia wszystkie sesje użytkownika, w tym bieżącą. Frontend musi umożliwić zapisanie kodów przed przekierowaniem do logowania. Kod TOTP wykorzystany podczas potwierdzenia nie może zostać ponownie użyty w tym samym lub wcześniejszym kroku czasowym. Limit: 5 żądań na minutę na użytkownika, współdzielony przez operacje zarządzania 2FA.',
    tags: ['Two-Factor Authentication'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/TwoFactorConfirmRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'TOTP zostało aktywowane. Zwrócono kody odzyskiwania i unieważniono wszystkie dotychczasowe sesje.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/RecoveryCodesResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/TwoFactorManagementUnauthorized'
        ),
        new OA\Response(
            response: 409,
            ref: '#/components/responses/TwoFactorStateConflict'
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
#[OA\Operation\Delete(
    path: '/auth/2fa',
    operationId: 'disableTwoFactor',
    summary: 'Wyłączenie uwierzytelniania dwuskładnikowego',
    description: 'Wymaga aktywnej sesji, aktualnego hasła oraz kodu TOTP lub jednorazowego kodu odzyskiwania. Usuwa konfigurację TOTP i wszystkie kody odzyskiwania oraz unieważnia wszystkie sesje użytkownika, w tym bieżącą. Użytkownik musi zalogować się ponownie. Limit: 5 żądań na minutę na użytkownika, współdzielony przez operacje zarządzania 2FA.',
    tags: ['Two-Factor Authentication'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/TwoFactorReauthenticateRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Uwierzytelnianie dwuskładnikowe zostało wyłączone, a wszystkie dotychczasowe sesje unieważnione.',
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
            response: 401,
            ref: '#/components/responses/TwoFactorManagementUnauthorized'
        ),
        new OA\Response(
            response: 409,
            ref: '#/components/responses/TwoFactorStateConflict'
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
    path: '/auth/2fa/recovery-codes',
    operationId: 'regenerateRecoveryCodes',
    summary: 'Regeneracja kodów odzyskiwania',
    description: 'Wymaga aktywnej sesji, aktualnego hasła oraz kodu TOTP lub jednorazowego kodu odzyskiwania. Generuje 10 nowych kodów odzyskiwania i unieważnia wszystkie poprzednie kody. Nie zmienia sekretu TOTP ani nie unieważnia sesji użytkownika. Nowe kody są zwracane wyłącznie w odpowiedzi na tę operację. Limit: 5 żądań na minutę na użytkownika, współdzielony przez operacje zarządzania 2FA.',
    tags: ['Two-Factor Authentication'],
    security: [
        new OA\Security\Requirement(
            scheme: 'bearerAuth'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/TwoFactorReauthenticateRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Wygenerowano nowy zestaw kodów odzyskiwania. Poprzednie kody nie są już ważne.',
            headers: [
                new OA\Header(
                    header: 'Cache-Control',
                    ref: '#/components/headers/CacheControlNoStore'
                ),
            ],
            content: new OA\Schema(
                ref: '#/components/schemas/RecoveryCodesResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/TwoFactorManagementUnauthorized'
        ),
        new OA\Response(
            response: 409,
            ref: '#/components/responses/TwoFactorStateConflict'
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
    path: '/auth/2fa/verify',
    operationId: 'verifyTwoFactor',
    summary: 'Weryfikacja drugiego składnika logowania',
    description: 'Kończy proces logowania na podstawie challenge tokena otrzymanego z POST /auth/login oraz kodu TOTP lub jednorazowego kodu odzyskiwania. Challenge jest ważny przez 5 minut i pozwala na maksymalnie 5 nieudanych prób weryfikacji. Po poprawnej weryfikacji challenge zostaje wykorzystany, tworzona jest sesja oraz wydawany jest JWT i refresh cookie. Limit: 10 żądań na minutę na użytkownika, a dla nierozpoznanego challenge na IP.',
    tags: ['Two-Factor Authentication'],
    security: [],
    parameters: [
        new OA\Parameter(
            ref: '#/components/parameters/AuthCsrfHeader'
        ),
    ],
    requestBody: new OA\RequestBody(
        required: true,
        content: new OA\Schema(
            ref: '#/components/schemas/TwoFactorVerifyRequest'
        )
    ),
    responses: [
        new OA\Response(
            response: 200,
            description: 'Drugi składnik został zweryfikowany. Utworzono sesję, wydano JWT i ustawiono refresh cookie.',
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
                ref: '#/components/schemas/LoginSessionResponse'
            )
        ),
        new OA\Response(
            response: 400,
            ref: '#/components/responses/BadRequest'
        ),
        new OA\Response(
            response: 401,
            ref: '#/components/responses/TwoFactorVerificationUnauthorized'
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
final class TwoFactorEndpoints {}
