<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\IngredientController as CatalogController;
use App\Http\Requests\AdminIndexIngredientsRequest;
use App\Http\Requests\StoreIngredientRequest;
use App\Http\Requests\UpdateIngredientRequest;
use App\Http\Resources\AdminIngredientDetailResource;
use App\Models\Ingredient;
use App\Services\Ingredients\IngredientCatalogService;
use App\Services\Ingredients\IngredientSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Catalog management for administrators; lists inactive products too.
 */
class IngredientController extends CatalogController
{
    public function adminIndex(AdminIndexIngredientsRequest $request, IngredientSearch $search): JsonResponse
    {
        return $this->page($request, $search->paginate($request->filters(), activeOnly: false));
    }

    public function adminShow(Request $request, Ingredient $ingredient): JsonResponse
    {
        Gate::authorize('viewAsAdmin', $ingredient);

        return $this->detail($request, $ingredient);
    }

    public function store(StoreIngredientRequest $request, IngredientCatalogService $catalog): JsonResponse
    {
        return $this->detail($request, $catalog->create($request->payload()), 201);
    }

    public function update(
        UpdateIngredientRequest $request,
        Ingredient $ingredient,
        IngredientCatalogService $catalog,
    ): JsonResponse {
        return $this->detail($request, $catalog->update($ingredient, $request->payload()));
    }

    public function destroy(Ingredient $ingredient, IngredientCatalogService $catalog): JsonResponse
    {
        Gate::authorize('delete', $ingredient);

        $catalog->delete($ingredient);

        return response()->json(['data' => ['success' => true]]);
    }

    private function detail(Request $request, Ingredient $ingredient, int $status = 200): JsonResponse
    {
        $ingredient->load(['aliases', 'nutrition', 'sources']);

        return response()->json([
            'data' => (new AdminIngredientDetailResource($ingredient))->resolve($request),
        ], $status);
    }
}
