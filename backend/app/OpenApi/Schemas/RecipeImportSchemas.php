<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(
    component: 'ThemealdbSearchResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['items'],
            properties: [
                'items' => new OA\Schema(type: 'array', items: new OA\Schema(
                    type: 'object',
                    required: ['external_id', 'title', 'category', 'area', 'catalog_recipe_id', 'my_recipe_id'],
                    properties: [
                        'external_id' => new OA\Schema(type: 'string', example: '52772'),
                        'title' => new OA\Schema(type: 'string', example: 'Teriyaki Chicken Casserole'),
                        'category' => new OA\Schema(type: ['string', 'null'], example: 'Chicken'),
                        'area' => new OA\Schema(type: ['string', 'null'], example: 'Japanese'),
                        'catalog_recipe_id' => new OA\Schema(type: ['integer', 'null'], example: 12),
                        'my_recipe_id' => new OA\Schema(type: ['integer', 'null']),
                    ]
                )),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeImportRequest',
    type: 'object',
    required: ['external_id'],
    additionalProperties: false,
    properties: [
        'external_id' => new OA\Schema(type: 'string', pattern: '^[1-9][0-9]{0,19}$', example: '52772'),
    ]
)]
#[OA\Schema(
    component: 'RecipeImportExistingResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['recipe_id', 'already_exists'],
            properties: [
                'recipe_id' => new OA\Schema(type: 'integer', minimum: 1),
                'already_exists' => new OA\Schema(type: 'boolean', const: true),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeImportAcceptedResponse',
    type: 'object',
    required: ['data'],
    properties: [
        'data' => new OA\Schema(
            type: 'object',
            required: ['id', 'status'],
            properties: [
                'id' => new OA\Schema(type: 'string', format: 'uuid'),
                'status' => new OA\Schema(type: 'string', enum: ['queued', 'running']),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeProvenance',
    type: 'object',
    description: 'Pochodzenie zaimportowanego przepisu (#52).',
    required: ['name', 'url', 'external_id', 'source_url', 'category', 'area', 'meal_role', 'image'],
    properties: [
        'name' => new OA\Schema(type: 'string', example: 'TheMealDB'),
        'url' => new OA\Schema(type: 'string', format: 'uri', example: 'https://www.themealdb.com/meal/52772'),
        'external_id' => new OA\Schema(type: 'string', example: '52772'),
        'source_url' => new OA\Schema(type: ['string', 'null'], description: 'Strona autora wskazana przez źródło.'),
        'category' => new OA\Schema(type: ['string', 'null'], example: 'Chicken'),
        'area' => new OA\Schema(type: ['string', 'null'], example: 'Japanese'),
        'meal_role' => new OA\Schema(type: ['string', 'null'], description: 'Rola dla przyszłego planera: breakfast, snack lub main.', example: 'main'),
        'image' => new OA\Schema(
            type: ['object', 'null'],
            required: ['attribution', 'license', 'source_url'],
            properties: [
                'attribution' => new OA\Schema(type: 'string'),
                'license' => new OA\Schema(type: ['string', 'null'], description: 'null, gdy źródło nie potwierdza licencji.'),
                'source_url' => new OA\Schema(type: ['string', 'null']),
            ]
        ),
    ]
)]
#[OA\Schema(
    component: 'RecipeMissingData',
    type: 'object',
    description: 'Braki wyliczane z bieżącego stanu przepisu. Listy zawierają id pozycji składników.',
    required: ['servings', 'preparation_time', 'ingredient_ids', 'quantity_ids', 'unit_ids'],
    properties: [
        'servings' => new OA\Schema(type: 'boolean'),
        'preparation_time' => new OA\Schema(type: 'boolean'),
        'ingredient_ids' => new OA\Schema(type: 'array', items: new OA\Schema(type: 'integer')),
        'quantity_ids' => new OA\Schema(type: 'array', items: new OA\Schema(type: 'integer')),
        'unit_ids' => new OA\Schema(type: 'array', items: new OA\Schema(type: 'integer')),
    ]
)]
final class RecipeImportSchemas {}
