<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'UnitItem',
    type: 'object',
    required: ['id', 'code', 'name', 'symbol', 'dimension', 'conversion_factor', 'is_base', 'is_active'],
    properties: [
        'id' => new OA\Schema(type: 'integer', format: 'int64', example: 1),
        'code' => new OA\Schema(type: 'string', example: 'g'),
        'name' => new OA\Schema(type: 'string', example: 'Gram'),
        'symbol' => new OA\Schema(type: 'string', example: 'g'),
        'dimension' => new OA\Schema(type: 'string', enum: ['mass', 'volume', 'count'], example: 'mass'),
        'conversion_factor' => new OA\Schema(type: ['string', 'null'], example: '1.000000000'),
        'is_base' => new OA\Schema(type: 'boolean', example: true),
        'is_active' => new OA\Schema(type: 'boolean', example: true),
    ]
)]
#[OA\Schema(
    component: 'UnitListResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['items'],
            properties: [
                'items' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/UnitItem')),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeCategoryItem',
    type: 'object',
    required: ['id', 'name', 'slug', 'description'],
    properties: [
        'id' => new OA\Schema(type: 'integer', format: 'int64', example: 1),
        'name' => new OA\Schema(type: 'string', example: 'Śniadania'),
        'slug' => new OA\Schema(type: 'string', example: 'sniadania'),
        'description' => new OA\Schema(type: ['string', 'null'], example: 'Poranne posiłki na słodko i wytrawnie.'),
    ]
)]
#[OA\Schema(
    component: 'RecipeCategoryListResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['items'],
            properties: [
                'items' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeCategoryItem')),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeTagItem',
    type: 'object',
    required: ['id', 'name', 'slug'],
    properties: [
        'id' => new OA\Schema(type: 'integer', format: 'int64', example: 3),
        'name' => new OA\Schema(type: 'string', example: 'Szybkie'),
        'slug' => new OA\Schema(type: 'string', example: 'szybkie'),
    ]
)]
#[OA\Schema(
    component: 'RecipeTagListResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['items'],
            properties: [
                'items' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeTagItem')),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeImageMeta',
    type: 'object',
    required: ['url', 'mime_type', 'size_bytes', 'width', 'height', 'updated_at'],
    properties: [
        'url' => new OA\Schema(type: 'string', example: '/api/recipes/42/image'),
        'mime_type' => new OA\Schema(type: 'string', enum: ['image/jpeg', 'image/png', 'image/webp'], example: 'image/jpeg'),
        'size_bytes' => new OA\Schema(type: 'integer', format: 'int64', example: 245760),
        'width' => new OA\Schema(type: 'integer', example: 1200),
        'height' => new OA\Schema(type: 'integer', example: 800),
        'updated_at' => new OA\Schema(type: ['string', 'null'], format: 'date-time', example: '2026-12-18T18:00:00Z'),
    ]
)]
#[OA\Schema(
    component: 'RecipeImageResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(ref: '#/components/schemas/RecipeImageMeta'),
    ]
)]
#[OA\Schema(
    component: 'RecipeIngredientItem',
    type: 'object',
    required: [
        'id',
        'position',
        'ingredient_id',
        'ingredient',
        'unit_id',
        'unit',
        'quantity',
        'normalized_quantity',
        'normalized_unit',
        'is_normalized',
        'source_ingredient_name',
        'source_quantity_text',
        'notes',
    ],
    properties: [
        'id' => new OA\Schema(type: 'integer', format: 'int64', example: 10),
        'position' => new OA\Schema(type: 'integer', minimum: 1, example: 1),
        'ingredient_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', example: 12),
        'ingredient' => new OA\Schema(
            type: ['object', 'null'],
            properties: [
                'id' => new OA\Schema(type: 'integer', format: 'int64', example: 12),
                'name' => new OA\Schema(type: 'string', example: 'Mąka pszenna'),
                'is_active' => new OA\Schema(type: 'boolean', example: true),
            ]
        ),
        'unit_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', example: 1),
        'unit' => new OA\Schema(
            type: ['object', 'null'],
            properties: [
                'id' => new OA\Schema(type: 'integer', format: 'int64', example: 1),
                'code' => new OA\Schema(type: 'string', example: 'kg'),
                'name' => new OA\Schema(type: 'string', example: 'Kilogram'),
                'symbol' => new OA\Schema(type: 'string', example: 'kg'),
                'dimension' => new OA\Schema(type: 'string', enum: ['mass', 'volume', 'count'], example: 'mass'),
                'is_base' => new OA\Schema(type: 'boolean', example: false),
                'is_active' => new OA\Schema(type: 'boolean', example: true),
            ]
        ),
        'quantity' => new OA\Schema(type: ['string', 'null'], example: '0.250000'),
        'normalized_quantity' => new OA\Schema(type: ['string', 'null'], example: '250.000000'),
        'normalized_unit' => new OA\Schema(
            type: ['object', 'null'],
            properties: [
                'id' => new OA\Schema(type: 'integer', format: 'int64', example: 1),
                'code' => new OA\Schema(type: 'string', example: 'g'),
                'name' => new OA\Schema(type: 'string', example: 'Gram'),
                'symbol' => new OA\Schema(type: 'string', example: 'g'),
                'dimension' => new OA\Schema(type: 'string', enum: ['mass', 'volume', 'count'], example: 'mass'),
            ]
        ),
        'is_normalized' => new OA\Schema(type: 'boolean', example: true),
        'source_ingredient_name' => new OA\Schema(type: ['string', 'null'], example: null),
        'source_quantity_text' => new OA\Schema(type: ['string', 'null'], example: null),
        'notes' => new OA\Schema(type: ['string', 'null'], example: 'Przesiana'),
    ]
)]
#[OA\Schema(
    component: 'RecipeStepItem',
    type: 'object',
    required: ['id', 'position', 'instruction'],
    properties: [
        'id' => new OA\Schema(type: 'integer', format: 'int64', example: 5),
        'position' => new OA\Schema(type: 'integer', minimum: 1, example: 1),
        'instruction' => new OA\Schema(type: 'string', example: 'Wymieszaj składniki na gładkie ciasto.'),
    ]
)]
#[OA\Schema(
    component: 'RecipeSummary',
    type: 'object',
    required: [
        'id',
        'owner_type',
        'title',
        'description',
        'preparation_time_minutes',
        'servings',
        'visibility',
        'source',
        'category',
        'tags',
        'image',
        'ingredients_count',
        'steps_count',
        'created_at',
        'updated_at',
    ],
    properties: [
        'id' => new OA\Schema(type: 'integer', format: 'int64', example: 42),
        'owner_type' => new OA\Schema(type: 'string', enum: ['user', 'system'], example: 'user'),
        'title' => new OA\Schema(type: 'string', example: 'Naleśniki domowe'),
        'description' => new OA\Schema(type: ['string', 'null'], example: 'Klasyczne naleśniki na śniadanie.'),
        'preparation_time_minutes' => new OA\Schema(type: ['integer', 'null'], minimum: 0, example: 25),
        'servings' => new OA\Schema(type: ['integer', 'null'], minimum: 1, example: 4),
        'visibility' => new OA\Schema(type: 'string', enum: ['private', 'public'], example: 'private'),
        'source' => new OA\Schema(type: 'string', enum: ['manual', 'themealdb'], example: 'manual'),
        'category' => new OA\Schema(
            oneOf: [
                new OA\Schema(ref: '#/components/schemas/RecipeCategoryItem'),
                new OA\Schema(type: 'null'),
            ]
        ),
        'tags' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeTagItem')),
        'image' => new OA\Schema(
            oneOf: [
                new OA\Schema(ref: '#/components/schemas/RecipeImageMeta'),
                new OA\Schema(type: 'null'),
            ]
        ),
        'ingredients_count' => new OA\Schema(type: 'integer', minimum: 0, example: 3),
        'steps_count' => new OA\Schema(type: 'integer', minimum: 0, example: 2),
        'created_at' => new OA\Schema(type: ['string', 'null'], format: 'date-time', example: '2026-12-18T18:00:00Z'),
        'updated_at' => new OA\Schema(type: ['string', 'null'], format: 'date-time', example: '2026-12-18T18:10:00Z'),
    ]
)]
#[OA\Schema(
    component: 'RecipeDetail',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/RecipeSummary'),
        new OA\Schema(
            type: 'object',
            required: ['is_owner', 'ingredients', 'steps', 'provenance', 'missing'],
            properties: [
                'provenance' => new OA\Schema(
                    description: 'null dla przepisów wpisanych ręcznie.',
                    oneOf: [
                        new OA\Schema(ref: '#/components/schemas/RecipeProvenance'),
                        new OA\Schema(type: 'null'),
                    ]
                ),
                'missing' => new OA\Schema(ref: '#/components/schemas/RecipeMissingData'),
                'is_owner' => new OA\Schema(
                    type: 'boolean',
                    description: 'Informuje, czy przepis należy do aktualnie uwierzytelnionego użytkownika (dla gościa zawsze false).',
                    example: false
                ),
                'ingredients' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeIngredientItem')),
                'steps' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeStepItem')),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeListResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['items', 'pagination'],
            properties: [
                'items' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeSummary')),
                'pagination' => new OA\Schema(
                    type: 'object',
                    required: ['page', 'per_page', 'total', 'last_page'],
                    properties: [
                        'page' => new OA\Schema(type: 'integer', minimum: 1, example: 1),
                        'per_page' => new OA\Schema(type: 'integer', minimum: 1, maximum: 50, example: 12),
                        'total' => new OA\Schema(type: 'integer', minimum: 0, example: 3),
                        'last_page' => new OA\Schema(type: 'integer', minimum: 1, example: 1),
                    ]
                ),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeDetailResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(ref: '#/components/schemas/RecipeDetail'),
    ]
)]
#[OA\Schema(
    component: 'RecipeActionSuccessResponse',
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
    component: 'CreateRecipeIngredientInput',
    type: 'object',
    additionalProperties: false,
    required: ['ingredient_id', 'unit_id', 'quantity'],
    properties: [
        'ingredient_id' => new OA\Schema(type: 'integer', format: 'int64', minimum: 1, example: 12),
        'unit_id' => new OA\Schema(type: 'integer', format: 'int64', minimum: 1, example: 1),
        'quantity' => new OA\Schema(
            type: 'string',
            pattern: '^[0-9]+(\.[0-9]{1,6}0*)?$',
            description: 'Dodatnia ilość jako ciąg dziesiętny z kropką (maks. 6 miejsc znaczących po przecinku).',
            example: '0.25'
        ),
        'notes' => new OA\Schema(type: ['string', 'null'], maxLength: 500, example: 'Przesiana'),
    ]
)]
#[OA\Schema(
    component: 'UpdateRecipeIngredientInput',
    type: 'object',
    additionalProperties: false,
    description: 'Nowe wiersze (bez id) wymagają aktywnego ingredient_id, aktywnego unit_id i dodatniej quantity. Istniejący wiersz (z id) może zachować dotychczasowy nieaktywny produkt/jednostkę albo opisowy składnik.',
    properties: [
        'id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', minimum: 1, example: 10),
        'ingredient_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', minimum: 1, example: 12),
        'unit_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', minimum: 1, example: 1),
        'quantity' => new OA\Schema(type: ['string', 'null'], pattern: '^[0-9]+(\.[0-9]{1,6}0*)?$', example: '250'),
        'notes' => new OA\Schema(type: ['string', 'null'], maxLength: 500, example: 'Przesiana'),
        'source_ingredient_name' => new OA\Schema(type: ['string', 'null'], maxLength: 255, example: null),
        'source_quantity_text' => new OA\Schema(type: ['string', 'null'], example: null),
    ]
)]
#[OA\Schema(
    component: 'RecipeStepInput',
    type: 'object',
    additionalProperties: false,
    required: ['instruction'],
    properties: [
        'instruction' => new OA\Schema(type: 'string', minLength: 1, maxLength: 2000, example: 'Wymieszaj składniki na gładkie ciasto.'),
    ]
)]
#[OA\Schema(
    component: 'CreateRecipeRequest',
    type: 'object',
    additionalProperties: false,
    required: ['title', 'servings', 'ingredients', 'steps'],
    properties: [
        'title' => new OA\Schema(type: 'string', minLength: 1, maxLength: 255, example: 'Naleśniki domowe'),
        'description' => new OA\Schema(type: ['string', 'null'], maxLength: 5000, example: 'Klasyczne naleśniki na śniadanie.'),
        'preparation_time_minutes' => new OA\Schema(type: ['integer', 'null'], minimum: 0, maximum: 10080, example: 25),
        'servings' => new OA\Schema(type: 'integer', minimum: 1, maximum: 100, example: 4),
        'category_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', minimum: 1, example: 1),
        'visibility' => new OA\Schema(type: 'string', enum: ['private', 'public'], default: 'private'),
        'tags' => new OA\Schema(
            type: 'array',
            maxItems: 10,
            items: new OA\Schema(type: 'string', minLength: 1, maxLength: 50),
            example: ['Szybkie', 'Na słodko']
        ),
        'ingredients' => new OA\Schema(
            type: 'array',
            minItems: 1,
            maxItems: 100,
            items: new OA\Schema(ref: '#/components/schemas/CreateRecipeIngredientInput')
        ),
        'steps' => new OA\Schema(
            type: 'array',
            minItems: 1,
            maxItems: 100,
            items: new OA\Schema(ref: '#/components/schemas/RecipeStepInput')
        ),
    ]
)]
#[OA\Schema(
    component: 'UpdateRecipeRequest',
    type: 'object',
    additionalProperties: false,
    description: 'Częściowa aktualizacja przepisu. Pominięte pola pozostają bez zmian; przekazane tablice ingredients, steps lub tags atomowo zastępują bieżący zestaw.',
    properties: [
        'title' => new OA\Schema(type: 'string', minLength: 1, maxLength: 255),
        'description' => new OA\Schema(type: ['string', 'null'], maxLength: 5000),
        'preparation_time_minutes' => new OA\Schema(type: ['integer', 'null'], minimum: 0, maximum: 10080),
        'servings' => new OA\Schema(type: 'integer', minimum: 1, maximum: 100),
        'category_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', minimum: 1),
        'visibility' => new OA\Schema(type: 'string', enum: ['private', 'public']),
        'tags' => new OA\Schema(
            type: 'array',
            maxItems: 10,
            items: new OA\Schema(type: 'string', minLength: 1, maxLength: 50)
        ),
        'ingredients' => new OA\Schema(
            type: 'array',
            minItems: 1,
            maxItems: 100,
            items: new OA\Schema(ref: '#/components/schemas/UpdateRecipeIngredientInput')
        ),
        'steps' => new OA\Schema(
            type: 'array',
            minItems: 1,
            maxItems: 100,
            items: new OA\Schema(ref: '#/components/schemas/RecipeStepInput')
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeNutritionStatus',
    type: 'string',
    enum: ['complete', 'partial', 'unavailable']
)]
#[OA\Schema(
    component: 'RecipeNutritionValue',
    type: 'object',
    required: ['value', 'status'],
    properties: [
        'value' => new OA\Schema(
            type: ['string', 'null'],
            pattern: '^[0-9]+\.[0-9]{4}$',
            description: 'Wartość w jednostce wskazanej nazwą pola. Tekst dziesiętny zaokrąglony HalfUp. Null oznacza brak wyniku.',
            example: '30.0000'
        ),
        'status' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionStatus'),
    ]
)]
#[OA\Schema(
    component: 'RecipeNutritionBreakdown',
    type: 'object',
    required: ['status', 'energy_kcal', 'protein_g', 'carbohydrates_g', 'fat_g'],
    properties: [
        'status' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionStatus'),
        'energy_kcal' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionValue'),
        'protein_g' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionValue'),
        'carbohydrates_g' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionValue'),
        'fat_g' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionValue'),
    ]
)]
#[OA\Schema(
    component: 'RecipeNutritionIssue',
    type: 'object',
    required: ['code', 'recipe_ingredient_id', 'nutrients', 'scopes'],
    properties: [
        'code' => new OA\Schema(
            type: 'string',
            enum: [
                'no_ingredients', 'missing_servings', 'missing_ingredient', 'missing_nutrition', 'missing_nutrient',
                'missing_quantity', 'missing_unit', 'incompatible_units', 'missing_density',
                'missing_unit_conversion', 'result_out_of_range',
            ],
            example: 'missing_nutrient'
        ),
        'recipe_ingredient_id' => new OA\Schema(type: ['integer', 'null'], description: 'Null dotyczy całego przepisu.', example: 17),
        'nutrients' => new OA\Schema(
            type: 'array',
            items: new OA\Schema(type: 'string', enum: ['energy_kcal', 'protein_g', 'carbohydrates_g', 'fat_g'])
        ),
        'scopes' => new OA\Schema(
            type: 'array',
            items: new OA\Schema(type: 'string', enum: ['total', 'per_serving', 'for_target_servings'])
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeNutritionResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['recipe_id', 'base_servings', 'target_servings', 'total', 'per_serving', 'for_target_servings', 'status', 'issues'],
            properties: [
                'recipe_id' => new OA\Schema(type: 'integer', example: 12),
                'base_servings' => new OA\Schema(type: ['integer', 'null'], minimum: 1, example: 4),
                'target_servings' => new OA\Schema(
                    type: ['integer', 'null'],
                    minimum: 1,
                    description: 'Przy nieznanej bazowej liczbie porcji zwraca null.',
                    example: 6
                ),
                'total' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionBreakdown'),
                'per_serving' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionBreakdown'),
                'for_target_servings' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionBreakdown'),
                'status' => new OA\Schema(ref: '#/components/schemas/RecipeNutritionStatus'),
                'issues' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeNutritionIssue')),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'ScaledRecipeResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['recipe_id', 'base_servings', 'target_servings', 'factor', 'failure', 'ingredients'],
            properties: [
                'recipe_id' => new OA\Schema(type: 'integer', format: 'int64', example: 42),
                'base_servings' => new OA\Schema(type: ['integer', 'null'], example: 4),
                'target_servings' => new OA\Schema(type: 'integer', example: 6),
                'factor' => new OA\Schema(type: ['string', 'null'], example: '1.500000'),
                'failure' => new OA\Schema(type: ['string', 'null'], enum: ['missing_servings', null], example: null),
                'ingredients' => new OA\Schema(
                    type: 'array',
                    items: new OA\Schema(
                        type: 'object',
                        required: [
                            'id',
                            'position',
                            'ingredient_id',
                            'ingredient',
                            'unit_id',
                            'unit',
                            'source_quantity',
                            'scaled_quantity',
                            'source_ingredient_name',
                            'source_quantity_text',
                            'notes',
                            'failure',
                        ],
                        properties: [
                            'id' => new OA\Schema(type: 'integer', format: 'int64', example: 10),
                            'position' => new OA\Schema(type: 'integer', example: 1),
                            'ingredient_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', example: 12),
                            'ingredient' => new OA\Schema(
                                type: ['object', 'null'],
                                properties: [
                                    'id' => new OA\Schema(type: 'integer', format: 'int64', example: 12),
                                    'name' => new OA\Schema(type: 'string', example: 'Mąka pszenna'),
                                    'is_active' => new OA\Schema(type: 'boolean', example: true),
                                ]
                            ),
                            'unit_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64', example: 1),
                            'unit' => new OA\Schema(
                                type: ['object', 'null'],
                                properties: [
                                    'id' => new OA\Schema(type: 'integer', format: 'int64', example: 1),
                                    'code' => new OA\Schema(type: 'string', example: 'g'),
                                    'name' => new OA\Schema(type: 'string', example: 'Gram'),
                                    'symbol' => new OA\Schema(type: 'string', example: 'g'),
                                    'dimension' => new OA\Schema(type: 'string', enum: ['mass', 'volume', 'count'], example: 'mass'),
                                ]
                            ),
                            'source_quantity' => new OA\Schema(type: ['string', 'null'], example: '200.000000'),
                            'scaled_quantity' => new OA\Schema(type: ['string', 'null'], example: '300.000000'),
                            'source_ingredient_name' => new OA\Schema(type: ['string', 'null'], example: null),
                            'source_quantity_text' => new OA\Schema(type: ['string', 'null'], example: null),
                            'notes' => new OA\Schema(type: ['string', 'null'], example: null),
                            'failure' => new OA\Schema(
                                type: ['string', 'null'],
                                enum: ['missing_quantity', 'result_out_of_range', null],
                                example: null
                            ),
                        ]
                    )
                ),
            ]
        ),
    ]
)]
final class RecipeSchemas {}
