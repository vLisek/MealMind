<?php

namespace App\Services\ThemealDb;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeSource;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Services\Recipes\RecipeImageService;
use App\Services\Recipes\RecipeTagResolver;
use App\Services\Units\RecipeIngredientNormalizer;
use Database\Seeders\RecipeCategorySeeder;
use Illuminate\Support\Facades\DB;

/**
 * Writes the shared catalog recipe of a TheMealDB record (#52). Used by the
 * bulk command and by user imports, so both map data the same way.
 *
 * An advisory lock per source id serializes concurrent imports; the partial
 * unique index on `(source, external_id)` backs it up in the database. An
 * existing recipe is left unchanged unless a refresh is requested, and a
 * refresh never touches user copies.
 */
class RecipeImporter
{
    public const CREATED = 'created';

    public const UPDATED = 'updated';

    public const EXISTING = 'existing';

    public function __construct(
        private readonly IngredientMatcher $matcher,
        private readonly MeasureParser $measures,
        private readonly CountableIngredients $countable,
        private readonly RecipeIngredientNormalizer $normalizer,
        private readonly RecipeTagResolver $tags,
        private readonly RecipeImageService $images,
    ) {}

    public function findCatalog(string $externalId): ?Recipe
    {
        return Recipe::query()
            ->where('owner_type', RecipeOwnerType::System->value)
            ->where('source', RecipeSource::TheMealDb->value)
            ->where('external_id', $externalId)
            ->first();
    }

    /**
     * @return array{recipe: Recipe, outcome: string}
     */
    public function import(MealData $meal, bool $refresh = false): array
    {
        $stale = null;

        $result = DB::transaction(function () use ($meal, $refresh, &$stale): array {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["themealdb:{$meal->externalId}"]);

            $recipe = $this->findCatalog($meal->externalId);

            if ($recipe !== null && ! $refresh) {
                return ['recipe' => $recipe, 'outcome' => self::EXISTING];
            }

            $outcome = $recipe === null ? self::CREATED : self::UPDATED;

            if ($recipe === null) {
                $recipe = new Recipe;
                $recipe->owner_type = RecipeOwnerType::System;
                $recipe->source = RecipeSource::TheMealDb;
                $recipe->external_id = $meal->externalId;
                $recipe->visibility = RecipeVisibility::Public;
            } else {
                // The copier holds a shared lock on this row, so a copy is made
                // either before this refresh or after it has committed.
                $recipe = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
                $recipe->ingredients()->delete();
                $recipe->steps()->delete();
            }

            $slug = CategoryMapper::categorySlug($meal->category);

            // Preparation time and servings stay null: the source has neither.
            $recipe->fill([
                'title' => $meal->title,
                'category_id' => $slug === null ? null : $this->categoryId($slug),
                'source_metadata' => [
                    'category' => $meal->category,
                    'area' => $meal->area,
                    'tags' => $meal->tags,
                    'source_url' => $meal->sourceUrl,
                    'youtube_url' => $meal->youtubeUrl,
                    'image_url' => $meal->imageUrl,
                    'creative_commons' => $meal->creativeCommons,
                    'fetched_at' => now()->utc()->toIso8601ZuluString(),
                ],
            ]);
            $recipe->save();
            $recipe->touch();

            if ($outcome === self::UPDATED) {
                $stale = $this->detachOutdatedPicture($recipe, $meal);
            }

            $this->saveIngredients($recipe, $meal->ingredients);

            foreach ($meal->steps as $index => $instruction) {
                $recipe->steps()->create(['position' => $index + 1, 'instruction' => $instruction]);
            }

            $recipe->tags()->sync($this->tags->resolveIds($this->tagRows($meal->tags)));

            return ['recipe' => $recipe->refresh(), 'outcome' => $outcome];
        });

        // Only after the commit: until then a reader may still see the record.
        if ($stale !== null) {
            $this->images->deleteFileQuietly($stale['disk'], $stale['path']);
        }

        return $result;
    }

    /**
     * A picture that no longer matches the refreshed source URL or Creative
     * Commons declaration is unlinked in the same transaction as the metadata,
     * so a copy never combines the old picture with the new metadata. The
     * recipe may stay without a picture until the download finishes.
     *
     * @return array{disk: string, path: string}|null
     */
    private function detachOutdatedPicture(Recipe $locked, MealData $meal): ?array
    {
        $image = $locked->image()->first();

        if ($image !== null
            && $image->source_url === $meal->imageUrl
            && ($image->license !== null) === $meal->creativeCommons) {
            return null;
        }

        return $this->images->detach($locked);
    }

    /**
     * @param  list<array{name: string, measure: ?string}>  $rows
     */
    /**
     * A user import may run before any catalog import, so the dictionary is
     * filled here when the category is missing (the seeder is idempotent).
     */
    private function categoryId(string $slug): ?int
    {
        $find = static fn (): ?int => RecipeCategory::query()->where('slug', $slug)->value('id');

        if (($id = $find()) === null) {
            app(RecipeCategorySeeder::class)->run();
            $id = $find();
        }

        return $id;
    }

    private function saveIngredients(Recipe $recipe, array $rows): void
    {
        $unitIds = Unit::query()->where('is_active', true)->pluck('id', 'code');

        foreach ($rows as $index => $row) {
            $ingredientId = $this->matcher->match($row['name']);
            $measure = $this->measures->parse($row['measure'], $this->countable->includes($row['name'], $ingredientId));
            $unitId = $measure->unitCode === null ? null : $unitIds->get($measure->unitCode);

            $ingredient = new RecipeIngredient([
                'ingredient_id' => $ingredientId,
                'unit_id' => $unitId,
                'quantity' => $unitId === null ? null : $measure->quantity,
                'source_ingredient_name' => $row['name'],
                'source_quantity_text' => $row['measure'],
                'position' => $index + 1,
            ]);
            $ingredient->recipe_id = $recipe->id;

            $this->normalizer->apply($ingredient);
            $ingredient->save();
        }
    }

    /**
     * @param  list<string>  $names
     * @return list<array{name: string, slug: string}>
     */
    private function tagRows(array $names): array
    {
        $rows = [];

        foreach ($names as $name) {
            $slug = $this->tags->toSlug($name);

            if ($slug !== '' && mb_strlen($slug) <= RecipeTagResolver::MAX_SLUG_LENGTH) {
                $rows[$slug] = ['name' => $name, 'slug' => $slug];
            }
        }

        return array_values($rows);
    }
}
