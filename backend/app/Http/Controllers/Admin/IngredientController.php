<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\IngredientController as CatalogController;
use App\Http\Requests\AdminIndexIngredientsRequest;
use App\Http\Resources\AdminIngredientDetailResource;
use App\Models\Ingredient;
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

        $ingredient->load(['aliases', 'nutrition', 'sources']);

        return response()->json([
            'data' => (new AdminIngredientDetailResource($ingredient))->resolve($request),
        ]);
    }
}
