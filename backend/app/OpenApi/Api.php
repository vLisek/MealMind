<?php

namespace App\OpenApi;

use OpenApi\Spec as OA;

#[OA\Info(
    title: 'MealMind REST API',
    version: '0.3.0',
    description: 'Interfejs REST API aplikacji MealMind — inteligentnej książki kucharskiej i planera posiłków.'
)]
#[OA\Server(
    url: 'http://localhost:8000/api',
    description: 'Lokalne środowisko deweloperskie'
)]
#[OA\Tag(
    name: 'System',
    description: 'Weryfikacja dostępności usług i komunikacji.'
)]
#[OA\Tag(
    name: 'Tasks',
    description: 'Tworzenie i monitorowanie zadań asynchronicznych.'
)]
#[OA\Tag(
    name: 'Authentication',
    description: 'Rejestracja, logowanie i zarządzanie sesją użytkownika.'
)]
#[OA\Tag(
    name: 'Password Reset',
    description: 'Odzyskiwanie dostępu do konta.'
)]
#[OA\Tag(
    name: 'Two-Factor Authentication',
    description: 'Uwierzytelnianie dwuskładnikowe TOTP i kody odzyskiwania.'
)]
#[OA\Tag(
    name: 'Profile',
    description: 'Zarządzanie profilem użytkownika oraz preferencjami i celami żywieniowymi.'
)]
#[OA\Tag(
    name: 'Ingredients',
    description: 'Centralny katalog produktów i wartości odżywczych.'
)]
#[OA\Tag(
    name: 'Admin Ingredients',
    description: 'Zarządzanie katalogiem produktów przez administratora.'
)]
#[OA\Tag(
    name: 'Dictionaries',
    description: 'Wspólne słowniki jednostek miary, kategorii i tagów przepisów (publicznych oraz chronionych).'
)]
#[OA\Tag(
    name: 'Recipes',
    description: 'Publiczny katalog przepisów, zarządzanie własnymi przepisami użytkownika (książka kucharska), skalowanie porcji, wartości odżywcze, klasyfikacja dietetyczna oraz zarządzanie zdjęciami.'
)]
#[OA\Security\Scheme\Http(
    component: 'bearerAuth',
    scheme: 'bearer',
    bearerFormat: 'JWT',
    description: 'Token dostępowy JWT otrzymany po pomyślnym uwierzytelnieniu. Wprowadź sam token, bez prefiksu Bearer.'
)]
#[OA\Security\Scheme(
    component: 'refreshCookie',
    type: 'apiKey',
    name: 'mealmind_refresh',
    in: 'cookie',
    description: 'Ciasteczko HttpOnly zarządzane przez przeglądarkę. Nie należy ręcznie odczytywać ani kopiować refresh tokena.'
)]
final class Api {}
