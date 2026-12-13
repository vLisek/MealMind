<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'UserProfile',
    type: 'object',
    required: [
        'diet_type',
        'allergies',
        'intolerances',
        'food_preferences',
        'food_restrictions',
        'nutrition_goal',
        'daily_calorie_target',
        'protein_target_g',
        'carbohydrate_target_g',
        'fat_target_g',
        'created_at',
        'updated_at',
    ],
    properties: [
        'diet_type' => new OA\Schema(
            type: ['string', 'null'],
            enum: ['omnivore', 'vegetarian', 'vegan', 'pescatarian', 'flexitarian', null],
            description: 'Preferowany rodzaj diety lub null przy braku preferencji.',
            example: 'vegetarian'
        ),
        'allergies' => new OA\Schema(
            type: 'array',
            description: 'Lista alergii pokarmowych (znormalizowane, unikalne identyfikatory lub własne pozycje).',
            maxItems: 50,
            uniqueItems: true,
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['peanuts']
        ),
        'intolerances' => new OA\Schema(
            type: 'array',
            description: 'Lista nietolerancji pokarmowych (znormalizowane, unikalne identyfikatory lub własne pozycje).',
            maxItems: 50,
            uniqueItems: true,
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['lactose']
        ),
        'food_preferences' => new OA\Schema(
            type: 'array',
            description: 'Preferencje żywieniowe i cechy potraw (np. spicy, quick, high_protein).',
            maxItems: 50,
            uniqueItems: true,
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['spicy', 'quick']
        ),
        'food_restrictions' => new OA\Schema(
            type: 'array',
            description: 'Składniki lub produkty, których użytkownik chce unikać (np. pork, alcohol).',
            maxItems: 50,
            uniqueItems: true,
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['alcohol']
        ),
        'nutrition_goal' => new OA\Schema(
            type: ['string', 'null'],
            enum: ['maintain', 'lose_weight', 'gain_muscle', null],
            description: 'Podstawowy cel żywieniowy użytkownika lub null przy braku określonego celu.',
            example: 'maintain'
        ),
        'daily_calorie_target' => new OA\Schema(
            type: ['integer', 'null'],
            minimum: 1,
            maximum: 10000,
            description: 'Samodzielnie określony dzienny cel kaloryczny (kcal/dzień) lub null.',
            example: 2200
        ),
        'protein_target_g' => new OA\Schema(
            type: ['number', 'null'],
            minimum: 0,
            maximum: 1000,
            multipleOf: 0.01,
            description: 'Dzienny cel białka (g/dzień, maks. 2 miejsca po przecinku). Wartość 0 oznacza jawnie ustawiony cel, null oznacza brak celu.',
            example: 120
        ),
        'carbohydrate_target_g' => new OA\Schema(
            type: ['number', 'null'],
            minimum: 0,
            maximum: 1000,
            multipleOf: 0.01,
            description: 'Dzienny cel węglowodanów (g/dzień, maks. 2 miejsca po przecinku).',
            example: 250
        ),
        'fat_target_g' => new OA\Schema(
            type: ['number', 'null'],
            minimum: 0,
            maximum: 1000,
            multipleOf: 0.01,
            description: 'Dzienny cel tłuszczu (g/dzień, maks. 2 miejsca po przecinku).',
            example: 80
        ),
        'created_at' => new OA\Schema(
            type: ['string', 'null'],
            format: 'date-time',
            example: '2026-12-13T10:00:00Z'
        ),
        'updated_at' => new OA\Schema(
            type: ['string', 'null'],
            format: 'date-time',
            example: '2026-12-13T12:00:00Z'
        ),
    ]
)]
#[OA\Schema(
    component: 'ProfileResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['user', 'profile'],
            properties: [
                'user' => new OA\Schema(
                    ref: '#/components/schemas/AuthUser'
                ),
                'profile' => new OA\Schema(
                    ref: '#/components/schemas/UserProfile'
                ),
            ]
        ),
    ],
    example: [
        'data' => [
            'user' => [
                'id' => 1,
                'name' => 'Jan Kowalski',
                'email' => 'jan@example.com',
                'role' => 'user',
                'two_factor_enabled' => false,
            ],
            'profile' => [
                'diet_type' => 'vegetarian',
                'allergies' => ['peanuts'],
                'intolerances' => ['lactose'],
                'food_preferences' => ['spicy', 'quick'],
                'food_restrictions' => ['alcohol'],
                'nutrition_goal' => 'maintain',
                'daily_calorie_target' => 2200,
                'protein_target_g' => 120,
                'carbohydrate_target_g' => 250,
                'fat_target_g' => 80,
                'created_at' => '2026-12-13T10:00:00Z',
                'updated_at' => '2026-12-13T12:00:00Z',
            ],
        ],
    ]
)]
#[OA\Schema(
    component: 'UpdateProfileRequest',
    type: 'object',
    additionalProperties: false,
    description: 'Częściowa aktualizacja profilu użytkownika. Pominięte pola pozostają bez zmian, null czyści pola nullable, [] czyści kolekcje, a pusty obiekt {} zwraca aktualny stan bez modyfikacji. Przesłanie nieznanych lub niedozwolonych pól (np. email, password, role, user_id, auth_version) skutkuje HTTP 422 validation_failed.',
    properties: [
        'name' => new OA\Schema(
            type: 'string',
            minLength: 1,
            maxLength: 255,
            description: 'Nowa nazwa użytkownika (niepusta, bez znaków sterujących, niedozwolone null).',
            example: 'Jan Nowak'
        ),
        'diet_type' => new OA\Schema(
            type: ['string', 'null'],
            enum: ['omnivore', 'vegetarian', 'vegan', 'pescatarian', 'flexitarian', null],
            description: 'Preferowany rodzaj diety lub null, aby wyczyścić wartość.',
            example: 'vegan'
        ),
        'allergies' => new OA\Schema(
            type: 'array',
            maxItems: 50,
            uniqueItems: true,
            description: 'Tablica alergii (maks. 50 pozycji po maks. 64 znaki; [] czyści listę; null i obiekt JSON są odrzucane).',
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['peanuts', 'soy']
        ),
        'intolerances' => new OA\Schema(
            type: 'array',
            maxItems: 50,
            uniqueItems: true,
            description: 'Tablica nietolerancji pokarmowych (maks. 50 pozycji po maks. 64 znaki; [] czyści listę).',
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['lactose']
        ),
        'food_preferences' => new OA\Schema(
            type: 'array',
            maxItems: 50,
            uniqueItems: true,
            description: 'Tablica preferencji żywieniowych (maks. 50 pozycji po maks. 64 znaki; [] czyści listę).',
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['spicy', 'high_protein']
        ),
        'food_restrictions' => new OA\Schema(
            type: 'array',
            maxItems: 50,
            uniqueItems: true,
            description: 'Tablica ograniczeń żywieniowych (maks. 50 pozycji po maks. 64 znaki; [] czyści listę).',
            items: new OA\Schema(
                type: 'string',
                minLength: 1,
                maxLength: 64
            ),
            example: ['alcohol']
        ),
        'nutrition_goal' => new OA\Schema(
            type: ['string', 'null'],
            enum: ['maintain', 'lose_weight', 'gain_muscle', null],
            description: 'Cel żywieniowy lub null, aby wyczyścić wartość.',
            example: 'maintain'
        ),
        'daily_calorie_target' => new OA\Schema(
            type: ['integer', 'null'],
            minimum: 1,
            maximum: 10000,
            description: 'Dzienny cel kaloryczny (liczba całkowita 1–10000 kcal/dzień) lub null.',
            example: 2400
        ),
        'protein_target_g' => new OA\Schema(
            type: ['number', 'null'],
            minimum: 0,
            maximum: 1000,
            multipleOf: 0.01,
            description: 'Dzienny cel białka (0–1000 g/dzień, maks. 2 miejsca po przecinku) lub null.',
            example: 140
        ),
        'carbohydrate_target_g' => new OA\Schema(
            type: ['number', 'null'],
            minimum: 0,
            maximum: 1000,
            multipleOf: 0.01,
            description: 'Dzienny cel węglowodanów (0–1000 g/dzień, maks. 2 miejsca po przecinku) lub null.',
            example: 260
        ),
        'fat_target_g' => new OA\Schema(
            type: ['number', 'null'],
            minimum: 0,
            maximum: 1000,
            multipleOf: 0.01,
            description: 'Dzienny cel tłuszczu (0–1000 g/dzień, maks. 2 miejsca po przecinku) lub null.',
            example: 75.5
        ),
    ],
    example: [
        'name' => 'Jan Nowak',
        'diet_type' => 'vegan',
        'allergies' => ['peanuts', 'soy'],
        'daily_calorie_target' => 2400,
    ]
)]
final class ProfileSchemas {}
