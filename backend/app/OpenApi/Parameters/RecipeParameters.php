<?php

namespace App\OpenApi\Parameters;

use OpenApi\Spec as OA;

#[OA\Parameter(
    component: 'RecipeId',
    name: 'recipe',
    in: 'path',
    required: true,
    description: 'Identyfikator przepisu (od 1 do 18 cyfr, bez zera wiodącego). Nieznany lub cudzy prywatny przepis zwraca HTTP 404.',
    schema: new OA\Schema(type: 'integer', format: 'int64', minimum: 1, maximum: 999_999_999_999_999_999),
    example: 42
)]
#[OA\Parameter(
    component: 'RecipeQuery',
    name: 'q',
    in: 'query',
    required: false,
    description: 'Wyszukiwanie po tytule przepisu i przypisanych tagach (wszystkie słowa muszą wystąpić w tytule lub w jednym tagu).',
    schema: new OA\Schema(type: 'string', maxLength: 100),
    example: 'naleśniki'
)]
#[OA\Parameter(
    component: 'RecipeCategoryFilter',
    name: 'category_id',
    in: 'query',
    required: false,
    description: 'Filtrowanie po identyfikatorze kategorii przepisu.',
    schema: new OA\Schema(type: 'integer', format: 'int64', minimum: 1),
    example: 1
)]
#[OA\Parameter(
    component: 'RecipeTagFilter',
    name: 'tag',
    in: 'query',
    required: false,
    description: 'Filtrowanie po dokładnym slugu tagu.',
    schema: new OA\Schema(type: 'string', maxLength: 100),
    example: 'szybkie'
)]
#[OA\Parameter(
    component: 'RecipeVisibilityFilter',
    name: 'visibility',
    in: 'query',
    required: false,
    description: 'Filtrowanie po widoczności przepisu.',
    schema: new OA\Schema(type: 'string', enum: ['private', 'public'])
)]
#[OA\Parameter(
    component: 'RecipeMaxPrepTimeFilter',
    name: 'max_preparation_time',
    in: 'query',
    required: false,
    description: 'Maksymalny czas przygotowania w minutach (pomija przepisy z nieznanym czasem).',
    schema: new OA\Schema(type: 'integer', minimum: 0, maximum: 10080),
    example: 30
)]
#[OA\Parameter(
    component: 'PublicRecipeDietFilter',
    name: 'diet',
    in: 'query',
    required: false,
    description: 'Filtrowanie publicznego katalogu według potwierdzonej zgodności z dietą — zwraca wyłącznie przepisy, dla których klasyfikacja wybranej diety według reguł #49 ma status present (w tym wynikający z implikacji bardziej restrykcyjnej diety, nawet jeśli bezpośrednia ocena diety była nieznana). Statusy absent oraz unknown wykluczają przepis.',
    schema: new OA\Schema(type: 'string', enum: ['vegan', 'vegetarian', 'pescatarian']),
    example: 'vegan'
)]
#[OA\Parameter(
    component: 'RecipeSort',
    name: 'sort',
    in: 'query',
    required: false,
    description: 'Pole sortowania listy własnych przepisów.',
    schema: new OA\Schema(type: 'string', enum: ['created_at', 'updated_at', 'title', 'preparation_time_minutes'], default: 'created_at')
)]
#[OA\Parameter(
    component: 'PublicRecipeSort',
    name: 'sort',
    in: 'query',
    required: false,
    description: 'Pole sortowania publicznego katalogu przepisów (z deterministycznym porządkiem dodatkowym według id).',
    schema: new OA\Schema(type: 'string', enum: ['created_at', 'title', 'preparation_time_minutes'], default: 'created_at')
)]
#[OA\Parameter(
    component: 'RecipeDirection',
    name: 'direction',
    in: 'query',
    required: false,
    description: 'Kierunek sortowania (domyślnie asc dla title i preparation_time_minutes, desc dla pozostałych).',
    schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'])
)]
#[OA\Parameter(
    component: 'RecipePage',
    name: 'page',
    in: 'query',
    required: false,
    description: 'Numer strony wyników.',
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 1000000, default: 1)
)]
#[OA\Parameter(
    component: 'RecipePerPage',
    name: 'per_page',
    in: 'query',
    required: false,
    description: 'Liczba przepisów na stronie.',
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 12)
)]
#[OA\Parameter(
    component: 'RecipeTargetServings',
    name: 'servings',
    in: 'query',
    required: true,
    description: 'Docelowa liczba porcji do przeskalowania składników.',
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100),
    example: 6
)]
#[OA\Parameter(
    component: 'RecipeNutritionServings',
    name: 'servings',
    in: 'query',
    required: false,
    description: 'Docelowa liczba porcji. Domyślnie przyjmuje bazową liczbę porcji przepisu.',
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100),
    example: 6
)]
#[OA\Parameter(
    component: 'UnitDimensionFilter',
    name: 'dimension',
    in: 'query',
    required: false,
    description: 'Filtrowanie słownika jednostek według grupy (wymiaru).',
    schema: new OA\Schema(type: 'string', enum: ['mass', 'volume', 'count'])
)]
#[OA\Parameter(
    component: 'RecipeTagQuery',
    name: 'q',
    in: 'query',
    required: false,
    description: 'Fragment nazwy lub slugu tagu.',
    schema: new OA\Schema(type: 'string', maxLength: 50),
    example: 'szyb'
)]
#[OA\Parameter(
    component: 'RecipeTagLimit',
    name: 'limit',
    in: 'query',
    required: false,
    description: 'Maksymalna liczba zwracanych tagów.',
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 50, default: 30)
)]
final class RecipeParameters {}
