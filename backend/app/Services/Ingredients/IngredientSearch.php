<?php

namespace App\Services\Ingredients;

use App\Enums\NutrientField;
use App\Enums\NutritionStatus;
use App\Models\Ingredient;
use App\Services\Ingredients\Usda\UsdaCatalogWriter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Filtered, sorted and paginated catalog listing. Every filter is applied in
 * SQL before pagination.
 */
final class IngredientSearch
{
    /** Product added by hand, i.e. without any external source. */
    public const ORIGIN_MANUAL = 'manual';

    public const ORIGINS = [UsdaCatalogWriter::SOURCE, self::ORIGIN_MANUAL];

    private const SORT_COLUMNS = [
        // The normalized name sorts without regard to case and Polish letters.
        'name' => 'normalized_name',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    public function __construct(
        private readonly IngredientNameNormalizer $normalizer,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  validated query parameters
     * @return LengthAwarePaginator<int, Ingredient>
     */
    public function paginate(array $filters, bool $activeOnly): LengthAwarePaginator
    {
        $query = Ingredient::query()->with(['aliases', 'nutrition', 'sources']);

        if ($activeOnly) {
            $query->where('is_active', true);
        } elseif (isset($filters['is_active'])) {
            $query->where('is_active', filter_var($filters['is_active'], FILTER_VALIDATE_BOOL));
        }

        if (isset($filters['q'])) {
            $this->whereMatches($query, $filters['q']);
        }

        if (isset($filters['nutrition_status'])) {
            $this->whereNutritionStatus($query, NutritionStatus::from($filters['nutrition_status']));
        }

        if (isset($filters['source'])) {
            $this->whereOrigin($query, $filters['source']);
        }

        $direction = $filters['direction'] ?? 'asc';

        return $query
            ->orderBy(self::SORT_COLUMNS[$filters['sort'] ?? 'name'], $direction)
            ->orderBy('id')
            ->paginate(
                perPage: (int) ($filters['per_page'] ?? 20),
                page: (int) ($filters['page'] ?? 1),
            );
    }

    /**
     * Every word has to occur in the same name: either the main one or a single
     * alias. `whereHas` keeps each product once, however many aliases match.
     *
     * @param  Builder<Ingredient>  $query
     */
    private function whereMatches(Builder $query, string $search): void
    {
        $words = array_filter(
            explode(' ', $this->normalizer->normalize($search)),
            fn (string $word): bool => $word !== '',
        );

        // Text made of invisible characters only is the same as no search text:
        // the framework already trims some of them away before they get here.
        if ($words === []) {
            return;
        }

        $allWords = function (Builder $builder) use ($words): void {
            foreach ($words as $word) {
                // `%`, `_` and `\` typed by the user are ordinary characters.
                $builder->where('normalized_name', 'like', '%'.addcslashes($word, '\\%_').'%');
            }
        };

        $query->where(fn (Builder $builder) => $builder
            ->where($allWords)
            ->orWhereHas('aliases', $allWords));
    }

    /**
     * SQL counterpart of NutritionStatus::fromNutrition().
     *
     * @param  Builder<Ingredient>  $query
     */
    private function whereNutritionStatus(Builder $query, NutritionStatus $status): void
    {
        $anyKnown = function (Builder $builder): void {
            $builder->where(function (Builder $values): void {
                foreach (NutrientField::values() as $column) {
                    $values->orWhereNotNull($column);
                }
            });
        };

        $allKnown = function (Builder $builder): void {
            foreach (NutrientField::values() as $column) {
                $builder->whereNotNull($column);
            }
        };

        match ($status) {
            NutritionStatus::Complete => $query->whereHas('nutrition', $allKnown),
            NutritionStatus::Missing => $query->whereDoesntHave('nutrition', $anyKnown),
            NutritionStatus::Partial => $query
                ->whereHas('nutrition', $anyKnown)
                ->whereDoesntHave('nutrition', $allKnown),
        };
    }

    /**
     * Origin of the product itself, independent of where its nutrition values
     * currently come from.
     *
     * @param  Builder<Ingredient>  $query
     */
    private function whereOrigin(Builder $query, string $origin): void
    {
        if ($origin === self::ORIGIN_MANUAL) {
            $query->whereDoesntHave('sources');

            return;
        }

        $query->whereHas('sources', fn (Builder $sources) => $sources->where('source', $origin));
    }
}
