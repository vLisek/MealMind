<?php

namespace App\Services\Recipes;

use App\Models\RecipeTag;
use App\Services\Ingredients\IngredientNameNormalizer;

/**
 * Normalizes recipe tag labels to deterministic slugs and resolves them into
 * `recipe_tags` IDs safely under concurrent requests using PostgreSQL
 * `ON CONFLICT DO NOTHING`.
 */
final class RecipeTagResolver
{
    public const MAX_NAME_LENGTH = 50;

    public const MAX_SLUG_LENGTH = 100;

    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
    ) {}

    /**
     * Converts a raw tag label into a deterministic ASCII slug.
     * Returns an empty string when no alphanumeric characters remain.
     */
    public function toSlug(string $label): string
    {
        $normalized = $this->normalizer->normalize($label);

        if ($normalized === '') {
            return '';
        }

        $slug = preg_replace('/[^a-z0-9]+/', '-', $normalized) ?? '';

        return trim($slug, '-');
    }

    /**
     * Ensures every validated tag exists in `recipe_tags` and returns their IDs.
     *
     * Tags are sorted by slug before inserting to avoid deadlocks when
     * concurrent transactions create overlapping tag sets.
     *
     * @param  list<array{name: string, slug: string}>  $tags  unique by slug
     * @return list<int>
     */
    public function resolveIds(array $tags): array
    {
        if ($tags === []) {
            return [];
        }

        usort($tags, static fn (array $a, array $b): int => $a['slug'] <=> $b['slug']);

        $now = now();
        $rows = array_map(
            static fn (array $tag): array => [
                'name' => $tag['name'],
                'slug' => $tag['slug'],
                'created_at' => $now,
                'updated_at' => $now,
            ],
            $tags,
        );

        // PostgreSQL compiles insertOrIgnore to INSERT ... ON CONFLICT DO NOTHING,
        // which stays transaction-safe under concurrent creation of the same slug.
        RecipeTag::query()->insertOrIgnore($rows);

        $slugs = array_column($tags, 'slug');

        return RecipeTag::query()
            ->whereIn('slug', $slugs)
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
    }
}
