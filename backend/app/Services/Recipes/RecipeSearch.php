<?php

namespace App\Services\Recipes;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Ingredients\IngredientNameNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtered, sorted and paginated listing of a user's own cookbook recipes.
 * Every filter and sort runs in SQL before pagination.
 */
final class RecipeSearch
{
    public const DEFAULT_PER_PAGE = 12;

    public const SORTS = ['created_at', 'updated_at', 'title', 'preparation_time_minutes'];

    public const DIRECTIONS = ['asc', 'desc'];

    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  validated query parameters
     * @return LengthAwarePaginator<int, Recipe>
     */
    public function paginateForOwner(User $owner, array $filters): LengthAwarePaginator
    {
        $query = Recipe::query()
            ->where('owner_type', RecipeOwnerType::User->value)
            ->where('user_id', $owner->id)
            ->with(['category', 'tags', 'image'])
            ->withCount(['ingredients', 'steps']);

        if (isset($filters['q'])) {
            $this->whereMatches($query, (string) $filters['q']);
        }

        if (isset($filters['category_id'])) {
            $query->where('category_id', (int) $filters['category_id']);
        }

        if (isset($filters['tag'])) {
            $slug = (string) $filters['tag'];
            $query->whereHas('tags', static fn (Builder $tags) => $tags->where('slug', $slug));
        }

        if (isset($filters['visibility'])) {
            $query->where('visibility', RecipeVisibility::from((string) $filters['visibility'])->value);
        }

        if (isset($filters['max_preparation_time'])) {
            $query
                ->whereNotNull('preparation_time_minutes')
                ->where('preparation_time_minutes', '<=', (int) $filters['max_preparation_time']);
        }

        $sort = (string) ($filters['sort'] ?? 'created_at');
        $defaultDirection = in_array($sort, ['title', 'preparation_time_minutes'], true) ? 'asc' : 'desc';
        $direction = (string) ($filters['direction'] ?? $defaultDirection);

        $this->applySort($query, $sort, $direction);

        return $query->paginate(
            perPage: (int) ($filters['per_page'] ?? self::DEFAULT_PER_PAGE),
            page: (int) ($filters['page'] ?? 1),
        );
    }

    /**
     * Every search word must occur in the recipe title OR in a single attached tag.
     *
     * @param  Builder<Recipe>  $query
     */
    private function whereMatches(Builder $query, string $search): void
    {
        $rawWords = preg_split('/[\s\p{Z}]+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($rawWords === []) {
            return;
        }

        $query->where(function (Builder $builder) use ($rawWords): void {
            $builder
                ->where(function (Builder $titleQuery) use ($rawWords): void {
                    foreach ($rawWords as $word) {
                        $escaped = addcslashes($word, '\\%_');
                        $titleQuery->where('title', 'ilike', "%{$escaped}%");
                    }
                })
                ->orWhereHas('tags', function (Builder $tagQuery) use ($rawWords): void {
                    foreach ($rawWords as $word) {
                        $escapedRaw = addcslashes($word, '\\%_');
                        $normalized = $this->normalizer->normalize($word);
                        $slugPart = trim(preg_replace('/[^a-z0-9]+/', '-', $normalized) ?? '', '-');

                        $tagQuery->where(function (Builder $match) use ($escapedRaw, $slugPart): void {
                            $match->where('name', 'ilike', "%{$escapedRaw}%");

                            if ($slugPart !== '') {
                                $match->orWhere('slug', 'like', '%'.addcslashes($slugPart, '\\%_').'%');
                            }
                        });
                    }
                });
        });
    }

    /**
     * @param  Builder<Recipe>  $query
     */
    private function applySort(Builder $query, string $sort, string $direction): void
    {
        $safeDirection = $direction === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'title' => $query->orderByRaw("lower(title) {$safeDirection}"),
            'preparation_time_minutes' => $query->orderByRaw("preparation_time_minutes {$safeDirection} NULLS LAST"),
            default => $query->orderBy($sort, $safeDirection),
        };

        $query->orderBy('id', $safeDirection);
    }
}
