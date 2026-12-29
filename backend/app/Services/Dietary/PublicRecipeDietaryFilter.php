<?php

namespace App\Services\Dietary;

use App\Enums\DietaryPropertyStatus;
use App\Enums\DietaryPropertyType;
use App\Enums\DietType;
use App\Models\Recipe;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;

/**
 * SQL-level dietary filtering for the public recipe catalog (#50).
 *
 * Mirrors `RecipeDietaryClassifier` + `IngredientDietaryClassifier` (#49)
 * without loading the catalog into PHP memory or persisting derived flags:
 * - A recipe satisfies a diet filter iff it has at least one ingredient and
 *   EVERY `recipe_ingredients` row resolves to `present` for that diet.
 * - Off-catalog rows (`ingredient_id IS NULL`) and empty recipes resolve to
 *   `unknown` and are therefore excluded.
 * - Only documented assessments (valid non-blank `source` matching the DB
 *   CHECK and `IngredientDietaryProperty::normalizeSource()`) count as evidence.
 * - Diet hierarchy (`vegan` -> `vegetarian` -> `pescatarian`), conflicts
 *   between stricter `present` and looser `absent` diets, and `restriction`
 *   meat evidence (`beef`, `pork`) follow the exact same rules as #49.
 */
final class PublicRecipeDietaryFilter
{
    /** @var list<string> */
    public const SUPPORTED_DIETS = [
        DietType::Vegan->value,
        DietType::Vegetarian->value,
        DietType::Pescatarian->value,
    ];

    /** @var list<string> */
    private const MEAT_CODES = ['beef', 'pork'];

    /**
     * SQL expression equivalent to `IngredientDietaryProperty::normalizeSource($source) !== null`.
     * Matches the PostgreSQL CHECK in `2026_12_27_100100_enforce_dietary_assessment_integrity`.
     */
    private const DOCUMENTED_SOURCE_SQL = "idp.source IS NOT NULL AND btrim(idp.source, U&'\\0009\\000A\\000B\\000C\\000D\\0020\\0085\\00A0\\1680\\2000\\2001\\2002\\2003\\2004\\2005\\2006\\2007\\2008\\2009\\200A\\2028\\2029\\202F\\205F\\3000') COLLATE \"C\" !~ U&'^$|[\\0001-\\001F\\007F-\\009F]'";

    /**
     * Restricts `$query` to recipes whose `diet:{$diet}` classification is `present`.
     *
     * @param  Builder<Recipe>  $query
     */
    public function apply(Builder $query, string $diet): void
    {
        if (! in_array($diet, self::SUPPORTED_DIETS, true)) {
            throw new InvalidArgumentException("Unsupported dietary filter [{$diet}].");
        }

        // The target diet must exist in the dietary_properties dictionary so the
        // SQL filter stays consistent with RecipeDietaryClassifier when the
        // dictionary is empty or partially populated.
        $query->whereExists(function (QueryBuilder $dict) use ($diet): void {
            $dict->selectRaw('1')
                ->from('dietary_properties as dp_target')
                ->where('dp_target.type', DietaryPropertyType::Diet->value)
                ->where('dp_target.code', $diet);
        });

        // Empty recipes always classify as `unknown`.
        $query->whereExists(function (QueryBuilder $hasIngredients): void {
            $hasIngredients->selectRaw('1')
                ->from('recipe_ingredients as ri_any')
                ->whereColumn('ri_any.recipe_id', 'recipes.id');
        });

        // Every ingredient position must be linked to a catalog product that
        // independently resolves to `present` for the requested diet.
        $query->whereNotExists(function (QueryBuilder $failingRow) use ($diet): void {
            $failingRow->selectRaw('1')
                ->from('recipe_ingredients as ri')
                ->whereColumn('ri.recipe_id', 'recipes.id')
                ->where(function (QueryBuilder $disqualify) use ($diet): void {
                    // 1. Off-catalog descriptive row -> `unknown`.
                    $disqualify->whereNull('ri.ingredient_id')
                        // 2. Documented meat restriction (`beef` / `pork`) -> `absent` (or conflict).
                        ->orWhereExists(function (QueryBuilder $meat): void {
                            $this->documentedAssessmentQuery(
                                $meat,
                                DietaryPropertyType::Restriction,
                                self::MEAT_CODES,
                                DietaryPropertyStatus::Present,
                            );
                        })
                        // 3. Documented `absent` on target or any looser diet -> `absent` (or conflict).
                        ->orWhereExists(function (QueryBuilder $absent) use ($diet): void {
                            $this->documentedAssessmentQuery(
                                $absent,
                                DietaryPropertyType::Diet,
                                $this->sameOrLooserDiets($diet),
                                DietaryPropertyStatus::Absent,
                            );
                        })
                        // 4. Missing uncontested `present` evidence on target or a stricter diet -> `unknown`.
                        ->orWhere(function (QueryBuilder $noUncontestedPresent) use ($diet): void {
                            $this->whereNoUncontestedPresentEvidence($noUncontestedPresent, $diet);
                        });
                });
        });
    }

    /**
     * Builds the negation of "has at least one uncontested documented `present`
     * diet assessment at or stricter than `$diet`".
     *
     * Note: when step 3 above already excluded `absent` on `$diet` and all looser
     * diets, the only remaining possible conflict for a stricter `present` diet
     * occurs for `pescatarian` when `vegan = present` and `vegetarian = absent`.
     */
    private function whereNoUncontestedPresentEvidence(QueryBuilder $query, string $diet): void
    {
        if ($diet === DietType::Vegan->value) {
            $query->whereNotExists(function (QueryBuilder $present): void {
                $this->documentedAssessmentQuery(
                    $present,
                    DietaryPropertyType::Diet,
                    [DietType::Vegan->value],
                    DietaryPropertyStatus::Present,
                );
            });

            return;
        }

        if ($diet === DietType::Vegetarian->value) {
            $query->whereNotExists(function (QueryBuilder $present): void {
                $this->documentedAssessmentQuery(
                    $present,
                    DietaryPropertyType::Diet,
                    [DietType::Vegan->value, DietType::Vegetarian->value],
                    DietaryPropertyStatus::Present,
                );
            });

            return;
        }

        // For `pescatarian`:
        // - `pescatarian = present` or `vegetarian = present` is uncontested
        //   (given `pescatarian` is not `absent`);
        // - `vegan = present` is uncontested only if `vegetarian` is not `absent`.
        $query->whereNotExists(function (QueryBuilder $directOrVeg): void {
            $this->documentedAssessmentQuery(
                $directOrVeg,
                DietaryPropertyType::Diet,
                [DietType::Vegetarian->value, DietType::Pescatarian->value],
                DietaryPropertyStatus::Present,
            );
        })->where(function (QueryBuilder $notUncontestedVegan): void {
            $notUncontestedVegan->whereNotExists(function (QueryBuilder $veganPresent): void {
                $this->documentedAssessmentQuery(
                    $veganPresent,
                    DietaryPropertyType::Diet,
                    [DietType::Vegan->value],
                    DietaryPropertyStatus::Present,
                );
            })->orWhereExists(function (QueryBuilder $vegAbsent): void {
                $this->documentedAssessmentQuery(
                    $vegAbsent,
                    DietaryPropertyType::Diet,
                    [DietType::Vegetarian->value],
                    DietaryPropertyStatus::Absent,
                );
            });
        });
    }

    /**
     * @return list<string>
     */
    private function sameOrLooserDiets(string $diet): array
    {
        return match ($diet) {
            DietType::Vegan->value => [
                DietType::Vegan->value,
                DietType::Vegetarian->value,
                DietType::Pescatarian->value,
            ],
            DietType::Vegetarian->value => [
                DietType::Vegetarian->value,
                DietType::Pescatarian->value,
            ],
            DietType::Pescatarian->value => [
                DietType::Pescatarian->value,
            ],
            default => throw new InvalidArgumentException("Unsupported dietary filter [{$diet}]."),
        };
    }

    /**
     * @param  list<string>  $codes
     */
    private function documentedAssessmentQuery(
        QueryBuilder $query,
        DietaryPropertyType $type,
        array $codes,
        DietaryPropertyStatus $status,
    ): void {
        $query->selectRaw('1')
            ->from('ingredient_dietary_properties as idp')
            ->join('dietary_properties as dp', 'dp.id', '=', 'idp.dietary_property_id')
            ->whereColumn('idp.ingredient_id', 'ri.ingredient_id')
            ->where('dp.type', $type->value)
            ->whereIn('dp.code', $codes)
            ->where('idp.status', $status->value)
            ->whereRaw(self::DOCUMENTED_SOURCE_SQL);
    }
}
