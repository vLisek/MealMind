<?php

namespace App\Services\Ingredients;

use App\Enums\NutrientField;
use App\Exceptions\Ingredients\IngredientInUse;
use App\Models\Ingredient;
use App\Models\IngredientAlias;
use App\Models\IngredientNutrition;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Manual changes of the catalog by an administrator. Every operation is one
 * transaction and locks the `ingredients` row first, in the same order as the
 * USDA import.
 */
final class IngredientCatalogService
{
    private const NUTRITION_MANUAL = 'manual';

    /** SQLSTATE of `ON DELETE RESTRICT` and of other foreign key violations. */
    private const REFERENCE_VIOLATIONS = ['23001', '23503'];

    /**
     * @param  array<string, mixed>  $data  validated payload
     */
    public function create(array $data): Ingredient
    {
        return DB::transaction(function () use ($data): Ingredient {
            $ingredient = Ingredient::query()->create($this->attributes($data));

            $ingredient->aliases()->createMany($data['aliases'] ?? []);

            if (is_array($data['nutrition'] ?? null)) {
                $nutrition = $this->newNutrition($ingredient->id);
                $nutrition->fill($data['nutrition'])->save();
            }

            return $ingredient->refresh();
        });
    }

    /**
     * Changes only what is present in `$data`.
     *
     * @param  array<string, mixed>  $data  validated payload
     */
    public function update(Ingredient $ingredient, array $data): Ingredient
    {
        return DB::transaction(function () use ($ingredient, $data): Ingredient {
            $locked = Ingredient::query()->lockForUpdate()->findOrFail($ingredient->id);
            $locked->fill($this->attributes($data));

            $related = false;

            if (array_key_exists('aliases', $data)) {
                $related = $this->replaceAliases($locked, $data['aliases']);
            }

            if (array_key_exists('nutrition', $data)) {
                $related = $this->changeNutrition($locked, $data['nutrition']) || $related;
            }

            if ($locked->isDirty()) {
                $locked->save();
            } elseif ($related) {
                $locked->touch();
            }

            return $locked->refresh();
        });
    }

    /**
     * @throws IngredientInUse
     */
    public function delete(Ingredient $ingredient): void
    {
        try {
            DB::transaction(function () use ($ingredient): void {
                // The row lock also makes a concurrent recipe insert wait.
                $locked = Ingredient::query()->lockForUpdate()->findOrFail($ingredient->id);

                if ($locked->recipeIngredients()->exists()) {
                    throw new IngredientInUse;
                }

                $locked->delete();
            });
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), self::REFERENCE_VIOLATIONS, true)) {
                throw new IngredientInUse;
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return array_intersect_key(
            $data,
            array_flip(['name', 'normalized_name', 'description', 'density_g_per_ml', 'is_active']),
        );
    }

    /**
     * @param  list<array{name: string, normalized_name: string, locale: string|null}>  $aliases
     */
    private function replaceAliases(Ingredient $ingredient, array $aliases): bool
    {
        $current = $ingredient->aliases()
            ->orderBy('id')
            ->get()
            ->map(fn (IngredientAlias $alias): array => [
                'name' => $alias->name,
                'normalized_name' => $alias->normalized_name,
                'locale' => $alias->locale,
            ])
            ->all();

        if ($current === $aliases) {
            return false;
        }

        $ingredient->aliases()->delete();
        $ingredient->aliases()->createMany($aliases);

        return true;
    }

    /**
     * A real change of any value makes the whole set manual; the link between
     * the product and its source in `ingredient_sources` stays. Sending the
     * same values again changes nothing.
     *
     * `null` removes the data: a manual record with four NULLs remains, so a
     * later import does not bring the values back.
     *
     * @param  array<string, string|null>|null  $values
     */
    private function changeNutrition(Ingredient $ingredient, ?array $values): bool
    {
        $nutrition = IngredientNutrition::query()
            ->where('ingredient_id', $ingredient->id)
            ->lockForUpdate()
            ->first();

        $clear = $values === null;
        $values ??= array_fill_keys(NutrientField::values(), null);

        if ($nutrition === null) {
            // Without a record every value is already unknown.
            if (! $clear && array_filter($values, fn (?string $value): bool => $value !== null) === []) {
                return false;
            }

            $nutrition = $this->newNutrition($ingredient->id);
        }

        // Decimal casts compare numerically, and tell NULL apart from zero.
        $nutrition->fill($values);

        $takeOver = $nutrition->source !== self::NUTRITION_MANUAL && ($clear || $nutrition->isDirty());

        if ($takeOver) {
            $nutrition->source = self::NUTRITION_MANUAL;
            $nutrition->ingredient_source_id = null;
        }

        if ($nutrition->exists && ! $nutrition->isDirty()) {
            return false;
        }

        $nutrition->save();

        return true;
    }

    private function newNutrition(int $ingredientId): IngredientNutrition
    {
        $nutrition = new IngredientNutrition;
        $nutrition->ingredient_id = $ingredientId;
        $nutrition->source = self::NUTRITION_MANUAL;

        return $nutrition;
    }
}
