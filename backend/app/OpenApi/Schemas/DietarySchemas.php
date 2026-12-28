<?php

namespace App\OpenApi\Schemas;

use OpenApi\Spec as OA;

#[OA\Schema(schema: 'DietaryClassificationReason', type: 'object', required: ['kind', 'status', 'property_code', 'source', 'recipe_ingredient_id'], properties: [
    'kind' => new OA\Schema(type: 'string'),
    'status' => new OA\Schema(type: 'string', enum: ['present', 'absent', 'may_contain', 'unknown']),
    'property_code' => new OA\Schema(type: ['string', 'null']),
    'source' => new OA\Schema(type: ['string', 'null']),
    'recipe_ingredient_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64'),
])]
#[OA\Schema(schema: 'DietaryPropertyClassification', type: 'object', required: ['type', 'code', 'status', 'incomplete', 'has_conflict', 'decisive_recipe_ingredient_ids', 'reasons'], properties: [
    'type' => new OA\Schema(type: 'string', enum: ['diet', 'allergen', 'intolerance', 'restriction']),
    'code' => new OA\Schema(type: 'string'),
    'status' => new OA\Schema(type: 'string', enum: ['present', 'absent', 'may_contain', 'unknown']),
    'incomplete' => new OA\Schema(type: 'boolean'),
    'has_conflict' => new OA\Schema(type: 'boolean'),
    'decisive_recipe_ingredient_ids' => new OA\Schema(type: 'array', items: new OA\Schema(type: 'integer', format: 'int64')),
    'reasons' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/DietaryClassificationReason')),
])]
#[OA\Schema(schema: 'RecipeDietaryClassificationResponse', type: 'object', required: ['data'], properties: [
    'data' => new OA\Schema(type: 'object', required: ['recipe_id', 'properties'], properties: [
        'recipe_id' => new OA\Schema(type: 'integer', format: 'int64'),
        'properties' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/DietaryPropertyClassification')),
    ]),
])]
#[OA\Schema(schema: 'RecipeCompatibilityRequirement', type: 'object', required: ['field', 'value', 'status', 'reason', 'classification', 'product_id', 'recipe_ingredient_ids'], properties: [
    'field' => new OA\Schema(type: 'string', enum: ['diet_type', 'allergies', 'intolerances', 'food_restrictions']),
    'value' => new OA\Schema(type: 'string'),
    'status' => new OA\Schema(type: 'string', enum: ['compatible', 'unknown', 'incompatible']),
    'reason' => new OA\Schema(type: 'string'),
    'classification' => new OA\Schema(anyOf: [new OA\Schema(ref: '#/components/schemas/DietaryPropertyClassification'), new OA\Schema(type: 'null')]),
    'product_id' => new OA\Schema(type: ['integer', 'null'], format: 'int64'),
    'recipe_ingredient_ids' => new OA\Schema(type: 'array', items: new OA\Schema(type: 'integer', format: 'int64')),
])]
#[OA\Schema(schema: 'RecipeCompatibilityPreference', type: 'object', required: ['field', 'value', 'fulfilled'], properties: [
    'field' => new OA\Schema(type: 'string', enum: ['diet_type', 'food_preferences']),
    'value' => new OA\Schema(type: 'string'),
    'fulfilled' => new OA\Schema(type: ['boolean', 'null']),
])]
#[OA\Schema(schema: 'RecipeCompatibilityResponse', type: 'object', required: ['data'], properties: [
    'data' => new OA\Schema(type: 'object', required: ['recipe_id', 'status', 'requirements', 'preferences'], properties: [
        'recipe_id' => new OA\Schema(type: 'integer', format: 'int64'),
        'status' => new OA\Schema(type: 'string', enum: ['compatible', 'unknown', 'incompatible']),
        'requirements' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeCompatibilityRequirement')),
        'preferences' => new OA\Schema(type: 'array', items: new OA\Schema(ref: '#/components/schemas/RecipeCompatibilityPreference')),
    ]),
])]
final class DietarySchemas {}
