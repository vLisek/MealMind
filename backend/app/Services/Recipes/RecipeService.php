<?php

namespace App\Services\Recipes;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\User;
use App\Services\Units\RecipeIngredientNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Transactional lifecycle service for user-owned cookbook recipes (#47).
 *
 * Keeps recipe metadata, ingredients (with #46 unit normalization), steps and
 * tags atomic under a single PostgreSQL transaction, and cleans up stored
 * image files only after recipe deletion succeeds.
 */
final class RecipeService
{
    public function __construct(
        private readonly RecipeIngredientNormalizer $normalizer,
        private readonly RecipeTagResolver $tagResolver,
        private readonly RecipeImageService $images,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated payload
     */
    public function create(User $owner, array $data): Recipe
    {
        return DB::transaction(function () use ($owner, $data): Recipe {
            $recipe = new Recipe($this->scalarAttributes($data));
            $recipe->user_id = $owner->id;
            $recipe->owner_type = RecipeOwnerType::User;
            $recipe->source = RecipeSource::Manual;
            $recipe->visibility = isset($data['visibility'])
                ? RecipeVisibility::from((string) $data['visibility'])
                : RecipeVisibility::Private;
            $recipe->save();

            $this->saveIngredients($recipe, $data['ingredients']);
            $this->saveSteps($recipe, $data['steps']);

            if (array_key_exists('tags', $data) && $data['tags'] !== []) {
                $recipe->tags()->sync($this->tagResolver->resolveIds($data['tags']));
            }

            return $recipe->refresh();
        });
    }

    /**
     * Updates only fields present in `$data`.
     *
     * @param  array<string, mixed>  $data  validated payload
     */
    public function update(Recipe $recipe, array $data): Recipe
    {
        return DB::transaction(function () use ($recipe, $data): Recipe {
            $locked = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
            $locked->fill($this->scalarAttributes($data));

            $relatedChanged = false;

            if (array_key_exists('ingredients', $data)) {
                $locked->ingredients()->delete();
                $this->saveIngredients($locked, $data['ingredients']);
                $relatedChanged = true;
            }

            if (array_key_exists('steps', $data)) {
                $locked->steps()->delete();
                $this->saveSteps($locked, $data['steps']);
                $relatedChanged = true;
            }

            if (array_key_exists('tags', $data)) {
                $tagIds = $this->tagResolver->resolveIds($data['tags']);
                $syncResult = $locked->tags()->sync($tagIds);

                if ($syncResult['attached'] !== [] || $syncResult['detached'] !== [] || $syncResult['updated'] !== []) {
                    $relatedChanged = true;
                }
            }

            if ($locked->isDirty()) {
                $locked->save();
            } elseif ($relatedChanged) {
                $locked->touch();
            }

            return $locked->refresh();
        });
    }

    public function delete(Recipe $recipe): void
    {
        /** @var array{disk: string, path: string}|null $imageFile */
        $imageFile = DB::transaction(function () use ($recipe): ?array {
            $locked = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
            $image = $locked->image()->lockForUpdate()->first();

            $file = $image === null ? null : [
                'disk' => $image->disk,
                'path' => $image->path,
            ];

            $locked->delete();

            return $file;
        });

        if ($imageFile !== null) {
            $this->images->deleteFileQuietly($imageFile['disk'], $imageFile['path']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function scalarAttributes(array $data): array
    {
        return array_intersect_key(
            $data,
            array_flip([
                'title',
                'description',
                'preparation_time_minutes',
                'servings',
                'category_id',
                'visibility',
            ]),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function saveIngredients(Recipe $recipe, array $rows): void
    {
        foreach ($rows as $index => $row) {
            $ingredient = new RecipeIngredient([
                'ingredient_id' => $row['ingredient_id'],
                'unit_id' => $row['unit_id'],
                'quantity' => $row['quantity'],
                'source_ingredient_name' => $row['source_ingredient_name'],
                'source_quantity_text' => $row['source_quantity_text'],
                'notes' => $row['notes'],
                'position' => $index + 1,
            ]);
            $ingredient->recipe_id = $recipe->id;

            // Normalize using standard unit factors only (#46). Unconvertible units
            // (e.g. pinch, clove) clear normalized_* cleanly without blocking save.
            $this->normalizer->apply($ingredient);
            $ingredient->save();
        }
    }

    /**
     * @param  list<array{instruction: string}>  $rows
     */
    private function saveSteps(Recipe $recipe, array $rows): void
    {
        foreach ($rows as $index => $row) {
            $recipe->steps()->create([
                'position' => $index + 1,
                'instruction' => $row['instruction'],
            ]);
        }
    }
}
