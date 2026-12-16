<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'IngredientAlias',
    type: 'object',
    required: ['name', 'locale'],
    properties: [
        'name' => new OA\Schema(type: 'string', example: 'Masło solone'),
        'locale' => new OA\Schema(
            type: ['string', 'null'],
            description: 'Język aliasu; null oznacza nazwę niezależną od języka. Katalog zapisuje pl, en albo null.',
            example: 'pl'
        ),
    ]
)]
#[OA\Schema(
    component: 'IngredientNutrition',
    type: ['object', 'null'],
    description: 'Wartości na 100 g produktu jako ciągi dziesiętne z 4 miejscami po przecinku. Pole null oznacza brak informacji, "0.0000" rzeczywiste zero. Cały obiekt jest null, gdy produkt nie ma rekordu żywienia.',
    required: ['energy_kcal', 'protein_g', 'carbohydrates_g', 'fat_g'],
    properties: [
        'energy_kcal' => new OA\Schema(type: ['string', 'null'], example: '717.0000'),
        'protein_g' => new OA\Schema(type: ['string', 'null'], example: '0.8500'),
        'carbohydrates_g' => new OA\Schema(type: ['string', 'null'], example: '0.0600'),
        'fat_g' => new OA\Schema(type: ['string', 'null'], example: null),
    ]
)]
#[OA\Schema(
    component: 'Ingredient',
    type: 'object',
    description: 'Element listy katalogu.',
    required: ['id', 'name', 'aliases', 'is_active', 'origin', 'nutrition_source', 'nutrition', 'nutrition_status'],
    properties: [
        'id' => new OA\Schema(type: 'integer', format: 'int64', example: 12),
        'name' => new OA\Schema(type: 'string', example: 'Butter, salted'),
        'aliases' => new OA\Schema(
            type: 'array',
            items: new OA\Schema(ref: '#/components/schemas/IngredientAlias')
        ),
        'is_active' => new OA\Schema(type: 'boolean', example: true),
        'origin' => new OA\Schema(
            type: 'string',
            description: 'Pochodzenie produktu: pierwsze źródło zewnętrzne według ID (usda_fdc albo identyfikator innego źródła) lub manual, gdy produkt nie ma źródeł. Nie oznacza, że źródło jest jedyne; pełną listę zwracają szczegóły administratora.',
            example: 'usda_fdc'
        ),
        'nutrition_source' => new OA\Schema(
            type: ['string', 'null'],
            description: 'Bieżące źródło wartości odżywczych (jak origin); null, gdy brak rekordu.',
            example: 'manual'
        ),
        'nutrition' => new OA\Schema(ref: '#/components/schemas/IngredientNutrition'),
        'nutrition_status' => new OA\Schema(
            type: 'string',
            enum: ['complete', 'partial', 'missing'],
            example: 'partial'
        ),
    ]
)]
#[OA\Schema(
    component: 'IngredientDetail',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/Ingredient'),
        new OA\Schema(
            type: 'object',
            required: ['description', 'density_g_per_ml', 'created_at', 'updated_at'],
            properties: [
                'description' => new OA\Schema(type: ['string', 'null'], example: null),
                'density_g_per_ml' => new OA\Schema(
                    type: ['string', 'null'],
                    description: 'Gęstość w g/ml, ciąg dziesiętny z 6 miejscami po przecinku.',
                    example: '0.911000'
                ),
                'created_at' => new OA\Schema(type: 'string', format: 'date-time', example: '2026-12-16T10:00:00Z'),
                'updated_at' => new OA\Schema(type: 'string', format: 'date-time', example: '2026-12-16T12:00:00Z'),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'IngredientSource',
    type: 'object',
    required: ['source', 'external_id', 'source_name', 'source_version', 'source_updated_at', 'imported_at'],
    properties: [
        'source' => new OA\Schema(type: 'string', example: 'usda_fdc'),
        'external_id' => new OA\Schema(type: 'string', description: 'Identyfikator w źródle (dla USDA: fdc_id).', example: '173410'),
        'source_name' => new OA\Schema(type: ['string', 'null'], example: 'Butter, salted'),
        'source_version' => new OA\Schema(type: ['string', 'null'], example: 'sr_legacy_2018-04'),
        'source_updated_at' => new OA\Schema(type: ['string', 'null'], format: 'date-time', example: null),
        'imported_at' => new OA\Schema(type: ['string', 'null'], format: 'date-time', example: '2026-12-16T10:00:00Z'),
    ]
)]
#[OA\Schema(
    component: 'AdminIngredientDetail',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/IngredientDetail'),
        new OA\Schema(
            type: 'object',
            required: ['sources'],
            properties: [
                'sources' => new OA\Schema(
                    type: 'array',
                    description: 'Metadane źródeł zewnętrznych; pusta tablica dla produktu ręcznego.',
                    items: new OA\Schema(ref: '#/components/schemas/IngredientSource')
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'IngredientListResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['items', 'pagination'],
            properties: [
                'items' => new OA\Schema(
                    type: 'array',
                    items: new OA\Schema(ref: '#/components/schemas/Ingredient')
                ),
                'pagination' => new OA\Schema(
                    type: 'object',
                    required: ['page', 'per_page', 'total', 'last_page'],
                    properties: [
                        'page' => new OA\Schema(type: 'integer', minimum: 1, example: 1),
                        'per_page' => new OA\Schema(type: 'integer', minimum: 1, maximum: 100, example: 20),
                        'total' => new OA\Schema(type: 'integer', minimum: 0, example: 1),
                        'last_page' => new OA\Schema(type: 'integer', minimum: 1, example: 1),
                    ]
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'IngredientResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(ref: '#/components/schemas/IngredientDetail'),
    ]
)]
#[OA\Schema(
    component: 'AdminIngredientResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(ref: '#/components/schemas/AdminIngredientDetail'),
    ]
)]
#[OA\Schema(
    component: 'IngredientDeletedResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['success'],
            properties: [
                'success' => new OA\Schema(type: 'boolean', const: true),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'IngredientAliasInput',
    type: 'object',
    additionalProperties: false,
    required: ['name'],
    properties: [
        'name' => new OA\Schema(
            type: 'string',
            minLength: 1,
            maxLength: 255,
            description: 'Nazwa bez znaków sterujących; różna po normalizacji od pozostałych aliasów produktu.',
            example: 'Masło solone'
        ),
        'locale' => new OA\Schema(type: ['string', 'null'], enum: ['pl', 'en', null], example: 'pl'),
    ]
)]
#[OA\Schema(
    component: 'IngredientNutritionInput',
    type: ['object', 'null'],
    additionalProperties: false,
    description: 'Wartości na 100 g jako ciągi dziesiętne z kropką (maks. 4 miejsca znaczące po przecinku; dodatkowe końcowe zera są dozwolone, nic nie jest zaokrąglane). Liczby JSON są odrzucane.',
    properties: [
        'energy_kcal' => new OA\Schema(
            type: ['string', 'null'],
            pattern: '^[0-9]+(\.[0-9]{1,4}0*)?$',
            description: 'Energia 0–1000 kcal.',
            example: '717'
        ),
        'protein_g' => new OA\Schema(
            type: ['string', 'null'],
            pattern: '^[0-9]+(\.[0-9]{1,4}0*)?$',
            description: 'Białko 0–100 g.',
            example: '0.85'
        ),
        'carbohydrates_g' => new OA\Schema(
            type: ['string', 'null'],
            pattern: '^[0-9]+(\.[0-9]{1,4}0*)?$',
            description: 'Węglowodany 0–100 g.',
            example: '0.06'
        ),
        'fat_g' => new OA\Schema(
            type: ['string', 'null'],
            pattern: '^[0-9]+(\.[0-9]{1,4}0*)?$',
            description: 'Tłuszcz 0–100 g.',
            example: '81.11'
        ),
    ]
)]
#[OA\Schema(
    component: 'CreateIngredientRequest',
    type: 'object',
    additionalProperties: false,
    description: 'Nowy produkt ręczny. Dozwolone są wyłącznie wymienione pola; inne (np. id, normalized_name, origin, sources) zwracają HTTP 422. Bez nutrition (lub z null) nie powstaje rekord żywienia.',
    required: ['name'],
    properties: [
        'name' => new OA\Schema(
            type: 'string',
            minLength: 1,
            maxLength: 255,
            description: 'Nazwa główna bez znaków sterujących; skrajne białe znaki są obcinane.',
            example: 'Butter, salted'
        ),
        'description' => new OA\Schema(
            type: ['string', 'null'],
            maxLength: 2000,
            description: 'Opis; dozwolone tabulatory i nowe linie. Pusty ciąg jest zapisywany jako null.',
            example: 'Masło extra, 82% tłuszczu.'
        ),
        'density_g_per_ml' => new OA\Schema(
            type: ['string', 'null'],
            pattern: '^[0-9]+(\.[0-9]{1,6}0*)?$',
            description: 'Gęstość w g/ml: ciąg dziesiętny większy od zera, mniejszy od 1000000, maks. 6 miejsc po przecinku (dodatkowe końcowe zera dozwolone, bez zaokrąglania).',
            example: '0.911'
        ),
        'is_active' => new OA\Schema(type: 'boolean', default: true),
        'aliases' => new OA\Schema(
            type: 'array',
            maxItems: 30,
            items: new OA\Schema(ref: '#/components/schemas/IngredientAliasInput')
        ),
        'nutrition' => new OA\Schema(ref: '#/components/schemas/IngredientNutritionInput'),
    ],
    example: [
        'name' => 'Butter, salted',
        'aliases' => [['name' => 'Masło solone', 'locale' => 'pl']],
        'nutrition' => ['energy_kcal' => '717', 'protein_g' => '0.85', 'fat_g' => null],
    ]
)]
#[OA\Schema(
    component: 'UpdateIngredientRequest',
    type: 'object',
    additionalProperties: false,
    description: 'Częściowa aktualizacja. Pominięte pola pozostają bez zmian, null czyści pola nullable, tablica aliases zastępuje cały zestaw ([] go czyści), obiekt nutrition zmienia przekazane wartości ({} niczego nie zmienia), a nutrition=null zapisuje ręczny rekord z czterema null. Rzeczywista zmiana wartości odżywczych zmienia ich źródło na manual.',
    properties: [
        'name' => new OA\Schema(
            type: 'string',
            minLength: 1,
            maxLength: 255,
            description: 'Nazwa główna bez znaków sterujących; null jest odrzucany.'
        ),
        'description' => new OA\Schema(type: ['string', 'null'], maxLength: 2000),
        'density_g_per_ml' => new OA\Schema(
            type: ['string', 'null'],
            pattern: '^[0-9]+(\.[0-9]{1,6}0*)?$',
            description: 'Gęstość w g/ml: większa od zera, mniejsza od 1000000, maks. 6 miejsc po przecinku (dodatkowe końcowe zera dozwolone, bez zaokrąglania).'
        ),
        'is_active' => new OA\Schema(type: 'boolean'),
        'aliases' => new OA\Schema(
            type: 'array',
            maxItems: 30,
            items: new OA\Schema(ref: '#/components/schemas/IngredientAliasInput')
        ),
        'nutrition' => new OA\Schema(ref: '#/components/schemas/IngredientNutritionInput'),
    ],
    example: [
        'is_active' => false,
        'nutrition' => ['fat_g' => '81.11'],
    ]
)]
final class IngredientSchemas {}
