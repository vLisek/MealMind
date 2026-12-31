<?php

namespace App\Services\ThemealDb;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Recipes\RecipeImageService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * Creates a user's independent copy of an imported catalog recipe (#52): own
 * ingredient, step and tag rows and an own image file. Catalog products, units
 * and dictionaries stay shared.
 *
 * A user has at most one copy per source recipe. An existing copy is returned
 * untouched.
 */
class RecipeCopier
{
    public function __construct(
        private readonly RecipeImageService $images,
    ) {}

    public function findCopy(User $user, string $source, string $externalId): ?Recipe
    {
        return Recipe::query()
            ->where('owner_type', RecipeOwnerType::User->value)
            ->where('user_id', $user->id)
            ->where('source', $source)
            ->where('external_id', $externalId)
            ->first();
    }

    /**
     * @return array{recipe: Recipe, existed: bool}
     */
    public function copy(User $user, Recipe $catalog): array
    {
        if ($catalog->owner_type !== RecipeOwnerType::System || $catalog->external_id === null) {
            throw new InvalidArgumentException('Only an imported catalog recipe can be copied.');
        }

        $newImage = null;

        try {
            return DB::transaction(function () use ($user, $catalog, &$newImage): array {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [
                    "themealdb-copy:{$user->id}:{$catalog->external_id}",
                ]);

                $existing = $this->findCopy($user, $catalog->source->value, $catalog->external_id);

                if ($existing !== null) {
                    return ['recipe' => $existing, 'existed' => true];
                }

                // Keeps a concurrent refresh from changing the source mid-copy.
                $source = Recipe::query()->sharedLock()->findOrFail($catalog->id);

                $copy = new Recipe($source->only([
                    'title', 'description', 'preparation_time_minutes', 'servings', 'category_id', 'source_metadata',
                ]));
                $copy->user_id = $user->id;
                $copy->owner_type = RecipeOwnerType::User;
                $copy->visibility = RecipeVisibility::Private;
                $copy->source = $source->source;
                $copy->external_id = $source->external_id;
                $copy->source_recipe_id = $source->id;
                $copy->save();

                foreach ($source->ingredients()->get() as $row) {
                    $clone = $row->replicate();
                    $clone->recipe_id = $copy->id;
                    $clone->save();
                }

                foreach ($source->steps()->get() as $step) {
                    $copy->steps()->create($step->only(['position', 'instruction']));
                }

                $copy->tags()->sync($source->tags()->pluck('recipe_tags.id')->all());

                $image = $source->image()->first();

                if ($image !== null) {
                    $newImage = $this->images->duplicate($image, $copy);
                }

                return ['recipe' => $copy->refresh(), 'existed' => false];
            });
        } catch (Throwable $e) {
            if ($newImage !== null) {
                $this->images->deleteFileQuietly($newImage->disk, $newImage->path);
            }

            throw $e;
        }
    }
}
