<?php

namespace App\Services\Recipes;

use App\Enums\RecipeOwnerType;
use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Dietary\PublicRecipeDietaryFilter;
use App\Services\Ingredients\IngredientNameNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtered, sorted and paginated recipe listings for both the authenticated
 * user's cookbook (#47) and the public recipe catalog (#50).
 *
 * Every filter and sort executes in SQL before pagination with a deterministic
 * `id` tie-breaker, inside a single read-only MVCC snapshot so pagination
 * totals, page items, and eager-loaded relations never mix versions.
 */
final class RecipeSearch
{
    public const DEFAULT_PER_PAGE = 12;

    public const SORTS = ['created_at', 'updated_at', 'title', 'preparation_time_minutes'];

    /**
     * Public catalog sort fields (#50). Extend this list and `applySort()` when
     * aggregated recipe ratings are introduced in #53.
     */
    public const PUBLIC_SORTS = ['created_at', 'title', 'preparation_time_minutes'];

    public const DIRECTIONS = ['asc', 'desc'];

    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
        private readonly PublicRecipeDietaryFilter $dietaryFilter,
        private readonly ReadSnapshot $snapshot,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  validated query parameters
     * @return LengthAwarePaginator<int, Recipe>
     */
    public function paginateForOwner(User $owner, array $filters): LengthAwarePaginator
    {
        return $this->snapshot->run(function () use ($owner, $filters): LengthAwarePaginator {
            $query = $this->baseQuery()
                ->where('owner_type', RecipeOwnerType::User->value)
                ->where('user_id', $owner->id);

            if (isset($filters['visibility'])) {
                $query->where('visibility', RecipeVisibility::from((string) $filters['visibility'])->value);
            }

            return $this->applyCommonFiltersAndPaginate($query, $filters);
        });
    }

    /**
     * Paginates publicly visible recipes (both user-shared and system catalog).
     *
     * @param  array<string, mixed>  $filters  validated query parameters
     * @return LengthAwarePaginator<int, Recipe>
     */
    public function paginateForPublic(array $filters): LengthAwarePaginator
    {
        return $this->snapshot->run(function () use ($filters): LengthAwarePaginator {
            $query = $this->baseQuery()
                ->where('visibility', RecipeVisibility::Public->value);

            if (isset($filters['diet'])) {
                $this->dietaryFilter->apply($query, (string) $filters['diet']);
            }

            return $this->applyCommonFiltersAndPaginate($query, $filters);
        });
    }

    /**
     * @return Builder<Recipe>
     */
    private function baseQuery(): Builder
    {
        return Recipe::query()
            ->with(['category', 'tags', 'image'])
            ->withCount(['ingredients', 'steps']);
    }

    /**
     * @param  Builder<Recipe>  $query
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Recipe>
     */
    private function applyCommonFiltersAndPaginate(Builder $query, array $filters): LengthAwarePaginator
    {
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
     * Applies primary sort column plus deterministic `id` tie-breaker.
     * New sort strategies (such as aggregated rating in #53) plug into this match.
     *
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
