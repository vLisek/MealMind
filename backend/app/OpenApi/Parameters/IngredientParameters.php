<?php

namespace App\OpenApi\Parameters;

use OpenApi\Spec as OA;

#[OA\Parameter(
    component: 'IngredientId',
    name: 'ingredient',
    in: 'path',
    required: true,
    description: 'Identyfikator produktu (dodatnia liczba całkowita). Każda inna wartość zwraca HTTP 404.',
    schema: new OA\Schema(type: 'integer', format: 'int64', minimum: 1),
    example: 12
)]
#[OA\Parameter(
    component: 'IngredientQuery',
    name: 'q',
    in: 'query',
    required: false,
    description: 'Wyszukiwanie po nazwie i aliasach, bez względu na wielkość liter i polskie znaki. Wszystkie słowa muszą wystąpić w jednej nazwie głównej albo w jednym aliasie. Znaki % i _ są zwykłym tekstem. Wartość pusta nie filtruje.',
    schema: new OA\Schema(type: 'string', maxLength: 100),
    example: 'maslo'
)]
#[OA\Parameter(
    component: 'IngredientPage',
    name: 'page',
    in: 'query',
    required: false,
    description: 'Numer strony. Strona za ostatnią zwraca pustą tablicę items.',
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 1000000, default: 1)
)]
#[OA\Parameter(
    component: 'IngredientPerPage',
    name: 'per_page',
    in: 'query',
    required: false,
    description: 'Liczba produktów na stronie.',
    schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 20)
)]
#[OA\Parameter(
    component: 'IngredientSort',
    name: 'sort',
    in: 'query',
    required: false,
    description: 'Pole sortowania. name porządkuje po nazwie znormalizowanej. Przy równych wartościach produkty są ułożone rosnąco po ID.',
    schema: new OA\Schema(type: 'string', enum: ['name', 'created_at', 'updated_at'], default: 'name')
)]
#[OA\Parameter(
    component: 'IngredientDirection',
    name: 'direction',
    in: 'query',
    required: false,
    description: 'Kierunek sortowania.',
    schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')
)]
#[OA\Parameter(
    component: 'IngredientNutritionStatus',
    name: 'nutrition_status',
    in: 'query',
    required: false,
    description: 'Kompletność danych: complete (cztery wartości), partial (od jednej do trzech), missing (żadna lub brak rekordu).',
    schema: new OA\Schema(type: 'string', enum: ['complete', 'partial', 'missing'])
)]
#[OA\Parameter(
    component: 'IngredientIsActive',
    name: 'is_active',
    in: 'query',
    required: false,
    description: 'Filtr aktywności (tylko administrator). Pominięty zwraca wszystkie produkty.',
    schema: new OA\Schema(type: 'string', enum: ['true', 'false', '1', '0'])
)]
#[OA\Parameter(
    component: 'IngredientOrigin',
    name: 'source',
    in: 'query',
    required: false,
    description: 'Powiązane źródło (tylko administrator), niezależne od bieżącego źródła wartości odżywczych: usda_fdc zwraca produkty powiązane z USDA (także gdy origin wskazuje inne źródło), manual produkty bez źródeł zewnętrznych.',
    schema: new OA\Schema(type: 'string', enum: ['usda_fdc', 'manual'])
)]
final class IngredientParameters {}
