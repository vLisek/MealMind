<?php

namespace App\Services\Recipes;

use App\Enums\UnitDimension;
use App\Models\Ingredient;
use App\Models\IngredientNutrition;
use App\Models\IngredientUnitConversion;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class RecipeNutritionReader
{
    public function read(int $recipeId): RecipeNutritionSnapshot
    {
        // A single statement shares one PostgreSQL snapshot even at READ COMMITTED.
        // Decimal inputs are emitted as strings so JSON decoding preserves their precision.
        $row = DB::selectOne(<<<'SQL'
            WITH unit_data AS (
                SELECT id, dimension, is_base, jsonb_build_object(
                    'id', id, 'code', code, 'dimension', dimension, 'is_base', is_base,
                    'conversion_factor', conversion_factor::text
                ) AS data
                FROM units
            )
            SELECT recipes.id, recipes.user_id, recipes.owner_type, recipes.visibility, recipes.servings,
                (SELECT data FROM unit_data WHERE dimension = ? AND is_base) AS gram,
                (
                    SELECT COALESCE(jsonb_agg(jsonb_build_object(
                        'id', ri.id, 'quantity', ri.quantity::text, 'unit', source_unit.data,
                        'product', CASE WHEN p.id IS NOT NULL THEN jsonb_build_object(
                            'id', p.id, 'density_g_per_ml', p.density_g_per_ml::text,
                            'nutrition', CASE WHEN n.ingredient_id IS NOT NULL THEN jsonb_build_object(
                                'energy_kcal', n.energy_kcal::text, 'protein_g', n.protein_g::text,
                                'carbohydrates_g', n.carbohydrates_g::text, 'fat_g', n.fat_g::text
                            ) END,
                            'conversions', (
                                SELECT COALESCE(jsonb_agg(jsonb_build_object(
                                    'id', c.id, 'unit_id', c.unit_id, 'unit', conversion_unit.data,
                                    'grams_per_unit', c.grams_per_unit::text,
                                    'milliliters_per_unit', c.milliliters_per_unit::text,
                                    'source', c.source
                                ) ORDER BY c.id), '[]'::jsonb)
                                FROM ingredient_unit_conversions AS c
                                JOIN unit_data AS conversion_unit ON conversion_unit.id = c.unit_id
                                WHERE c.ingredient_id = p.id
                            )
                        ) END
                    ) ORDER BY ri.position), '[]'::jsonb)
                    FROM recipe_ingredients AS ri
                    LEFT JOIN unit_data AS source_unit ON source_unit.id = ri.unit_id
                    LEFT JOIN ingredients AS p ON p.id = ri.ingredient_id
                    LEFT JOIN ingredient_nutrition AS n ON n.ingredient_id = p.id
                    WHERE ri.recipe_id = recipes.id
                ) AS nutrition_rows
            FROM recipes
            WHERE recipes.id = ?
            SQL, [UnitDimension::Mass->value, $recipeId]);

        if ($row === null) {
            throw (new ModelNotFoundException)->setModel(Recipe::class, [$recipeId]);
        }

        $ingredients = json_decode($row->nutrition_rows, true, flags: JSON_THROW_ON_ERROR);
        $gram = $row->gram === null ? null : json_decode($row->gram, true, flags: JSON_THROW_ON_ERROR);
        unset($row->nutrition_rows, $row->gram);

        $recipe = (new Recipe)->newFromBuilder((array) $row);
        $recipe->setRelation('ingredients', new Collection(array_map($this->ingredient(...), $ingredients)));

        return new RecipeNutritionSnapshot($recipe, $gram === null ? null : (new Unit)->newFromBuilder($gram));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ingredient(array $data): RecipeIngredient
    {
        $row = (new RecipeIngredient)->newFromBuilder(['id' => $data['id'], 'quantity' => $data['quantity']]);
        $row->setRelation('unit', $data['unit'] === null ? null : (new Unit)->newFromBuilder($data['unit']));
        $row->setRelation('ingredient', $data['product'] === null ? null : $this->product($data['product']));

        return $row;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function product(array $data): Ingredient
    {
        $product = (new Ingredient)->newFromBuilder([
            'id' => $data['id'],
            'density_g_per_ml' => $data['density_g_per_ml'],
        ]);
        $product->setRelation(
            'nutrition',
            $data['nutrition'] === null ? null : (new IngredientNutrition)->newFromBuilder($data['nutrition']),
        );
        $conversions = [];
        foreach ($data['conversions'] as $conversion) {
            $unit = (new Unit)->newFromBuilder($conversion['unit']);
            unset($conversion['unit']);

            $entry = (new IngredientUnitConversion)->newFromBuilder($conversion);
            $entry->setRelation('unit', $unit);
            $conversions[] = $entry;
        }
        $product->setRelation('unitConversions', new Collection($conversions));

        return $product;
    }
}
