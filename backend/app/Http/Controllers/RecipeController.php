<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexPublicRecipesRequest;
use App\Http\Requests\IndexRecipesRequest;
use App\Http\Requests\RecipeNutritionRequest;
use App\Http\Requests\ScaleRecipeRequest;
use App\Http\Requests\StoreRecipeRequest;
use App\Http\Requests\UpdateRecipeRequest;
use App\Http\Resources\RecipeDetailResource;
use App\Http\Resources\RecipeDietaryResource;
use App\Http\Resources\RecipeNutritionResource;
use App\Http\Resources\RecipeResource;
use App\Http\Resources\ScaledRecipeResource;
use App\Models\Recipe;
use App\Services\Dietary\RecipeDietaryQuery;
use App\Services\Recipes\ReadSnapshot;
use App\Services\Recipes\RecipeNutritionCalculator;
use App\Services\Recipes\RecipeScaler;
use App\Services\Recipes\RecipeSearch;
use App\Services\Recipes\RecipeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RecipeController extends Controller
{
    public function dietaryClassification(Request $request, int $recipe, RecipeDietaryQuery $query): JsonResponse
    {
        return $this->dietaryResponse($request, $recipe, $query, false);
    }

    public function compatibility(Request $request, int $recipe, RecipeDietaryQuery $query): JsonResponse
    {
        return $this->dietaryResponse($request, $recipe, $query, true);
    }

    private function dietaryResponse(Request $request, int $recipe, RecipeDietaryQuery $query, bool $personal): JsonResponse
    {
        $result = $query->read($recipe, $request->user(), $personal);

        return response()->json([
            'data' => (new RecipeDietaryResource($recipe, $result))->resolve($request),
        ])->header('Cache-Control', 'no-store');
    }

    public function publicIndex(IndexPublicRecipesRequest $request, RecipeSearch $search): JsonResponse
    {
        $page = $search->paginateForPublic($request->filters());

        return response()->json([
            'data' => [
                'items' => RecipeResource::collection($page->items())->resolve($request),
                'pagination' => [
                    'page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function index(IndexRecipesRequest $request, RecipeSearch $search): JsonResponse
    {
        $page = $search->paginateForOwner($request->user(), $request->filters());

        return response()->json([
            'data' => [
                'items' => RecipeResource::collection($page->items())->resolve($request),
                'pagination' => [
                    'page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, int $recipe, ReadSnapshot $snapshot): JsonResponse
    {
        $loaded = $snapshot->run(function () use ($request, $recipe): Recipe {
            $record = Recipe::query()->findOrFail($recipe);
            Gate::forUser($request->user())->authorize('view', $record);

            $record->load([
                'category',
                'tags',
                'image',
                'ingredients.ingredient',
                'ingredients.unit',
                'ingredients.normalizedUnit',
                'steps',
            ]);

            return $record;
        });

        return response()->json([
            'data' => (new RecipeDetailResource($loaded))->resolve($request),
        ])->header('Cache-Control', 'no-store');
    }

    public function store(StoreRecipeRequest $request, RecipeService $recipes): JsonResponse
    {
        $recipe = $recipes->create($request->user(), $request->payload());

        return $this->detailResponse($request, $recipe, 201);
    }

    public function update(
        UpdateRecipeRequest $request,
        Recipe $recipe,
        RecipeService $recipes,
    ): JsonResponse {
        $updated = $recipes->update($recipe, $request->payload());

        return $this->detailResponse($request, $updated);
    }

    public function destroy(Recipe $recipe, RecipeService $recipes): JsonResponse
    {
        Gate::authorize('delete', $recipe);

        $recipes->delete($recipe);

        return response()->json([
            'data' => ['success' => true],
        ])->header('Cache-Control', 'no-store');
    }

    public function scaled(
        ScaleRecipeRequest $request,
        RecipeScaler $scaler,
    ): JsonResponse {
        $recipe = $request->recipe();
        $scaled = $scaler->scale($recipe, $request->targetServings());

        return response()->json([
            'data' => (new ScaledRecipeResource($recipe->id, $scaled))->resolve($request),
        ])->header('Cache-Control', 'no-store');
    }

    public function nutrition(
        RecipeNutritionRequest $request,
        RecipeNutritionCalculator $calculator,
    ): JsonResponse {
        $nutrition = $calculator->calculate($request->snapshot(), $request->targetServings());

        return response()->json([
            'data' => (new RecipeNutritionResource($nutrition))->resolve($request),
        ])->header('Cache-Control', 'no-store');
    }

    private function detailResponse(Request $request, Recipe $recipe, int $status = 200): JsonResponse
    {
        $recipe->load([
            'category',
            'tags',
            'image',
            'ingredients.ingredient',
            'ingredients.unit',
            'ingredients.normalizedUnit',
            'steps',
        ]);

        return response()->json([
            'data' => (new RecipeDetailResource($recipe))->resolve($request),
        ], $status)->header('Cache-Control', 'no-store');
    }
}
