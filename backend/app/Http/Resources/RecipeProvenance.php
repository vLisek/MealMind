<?php

namespace App\Http\Resources;

use App\Enums\RecipeSource;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Services\ThemealDb\CategoryMapper;

/**
 * The `provenance` and `missing` fields of the recipe detail (#52). Both are
 * derived from the current recipe, so completing a copy changes them.
 */
final class RecipeProvenance
{
    /**
     * Null for recipes written by hand.
     *
     * @return array<string, mixed>|null
     */
    public static function of(Recipe $recipe): ?array
    {
        if ($recipe->source !== RecipeSource::TheMealDb) {
            return null;
        }

        $metadata = $recipe->source_metadata ?? [];
        $image = $recipe->image;

        return [
            'name' => 'TheMealDB',
            'url' => 'https://www.themealdb.com/meal/'.rawurlencode((string) $recipe->external_id),
            'external_id' => $recipe->external_id,
            'source_url' => $metadata['source_url'] ?? null,
            'category' => $metadata['category'] ?? null,
            'area' => $metadata['area'] ?? null,
            'meal_role' => CategoryMapper::mealRole($metadata['category'] ?? null),
            // Present only while the picture is the imported one.
            'image' => $image === null || $image->attribution === null ? null : [
                'attribution' => $image->attribution,
                'license' => $image->license,
                'source_url' => $image->source_url,
            ],
        ];
    }

    /**
     * What still keeps the recipe from being complete, for any recipe.
     *
     * @return array{servings: bool, preparation_time: bool, ingredient_ids: list<int>, quantity_ids: list<int>, unit_ids: list<int>}
     */
    public static function missing(Recipe $recipe): array
    {
        $ids = static fn (string $column): array => $recipe->ingredients
            ->filter(static fn (RecipeIngredient $row): bool => $row->getAttribute($column) === null)
            ->pluck('id')
            ->values()
            ->all();

        return [
            'servings' => $recipe->servings === null,
            'preparation_time' => $recipe->preparation_time_minutes === null,
            // Rows (recipe_ingredients.id) without product, quantity or unit.
            'ingredient_ids' => $ids('ingredient_id'),
            'quantity_ids' => $ids('quantity'),
            'unit_ids' => $ids('unit_id'),
        ];
    }
}
