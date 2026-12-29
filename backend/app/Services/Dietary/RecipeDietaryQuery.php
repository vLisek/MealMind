<?php

namespace App\Services\Dietary;

use App\Models\DietaryProperty;
use App\Models\Ingredient;
use App\Models\IngredientDietaryProperty;
use App\Models\Recipe;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Ingredients\IngredientNameNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class RecipeDietaryQuery
{
    public function __construct(
        private readonly RecipeDietaryClassifier $classifier,
        private readonly RecipeCompatibilityEvaluator $evaluator,
        private readonly IngredientNameNormalizer $names,
    ) {}

    /** @return array<string, DietaryPropertyClassification>|RecipeCompatibility */
    public function read(int $recipeId, ?User $viewer, bool $personal = false): array|RecipeCompatibility
    {
        if ($personal && $viewer === null) {
            throw new InvalidArgumentException('Personalized dietary compatibility requires an authenticated user.');
        }

        return DB::transaction(function () use ($recipeId, $viewer, $personal): array|RecipeCompatibility {
            // As in #48, authorize and evaluate the same version. A repeatable snapshot
            // also covers the profile and the catalog lookups derived from its text.
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            $recipe = Recipe::query()->findOrFail($recipeId, ['id', 'user_id', 'owner_type', 'visibility']);
            Gate::forUser($viewer)->authorize('view', $recipe);

            $positions = $recipe->ingredients()->get(['id', 'ingredient_id']);
            $dictionary = DietaryProperty::query()->get(['id', 'type', 'code', 'name']);
            $assignments = IngredientDietaryProperty::query()
                ->whereIn('ingredient_id', $positions->pluck('ingredient_id')->filter()->unique()->values())
                ->get(['ingredient_id', 'dietary_property_id', 'status', 'source'])
                ->groupBy('ingredient_id')->all();
            $classification = $this->classifier->classify($dictionary, $positions, $assignments);
            if (! $personal) {
                return $classification;
            }

            $profile = $viewer->profile()->first() ?? new UserProfile;
            $names = [];
            $ids = [];
            foreach ($profile->food_restrictions as $restriction) {
                $normalized = $this->names->normalize($restriction);
                if (preg_match('/\Aingredient:([1-9][0-9]*)\z/', $normalized, $parts) === 1) {
                    $id = filter_var($parts[1], FILTER_VALIDATE_INT);
                    if ($id !== false) {
                        $ids[] = $id;
                    }
                } elseif ($normalized !== '') {
                    $names[] = $normalized;
                }
            }

            $products = Ingredient::query()
                ->with(['aliases' => fn ($aliases) => $aliases->whereIn('normalized_name', $names)])
                ->where(fn (Builder $query) => $query->whereIn('id', $ids)
                    ->orWhereIn('normalized_name', $names)
                    ->orWhereHas('aliases', fn (Builder $aliases) => $aliases->whereIn('normalized_name', $names)))
                ->get(['id', 'normalized_name']);

            return $this->evaluator->evaluate(
                $profile, $dictionary, $classification, $positions, $products, $products->flatMap->aliases,
            );
        });
    }
}
