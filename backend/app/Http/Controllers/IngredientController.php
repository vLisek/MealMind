<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexIngredientsRequest;
use App\Http\Resources\IngredientDetailResource;
use App\Http\Resources\IngredientResource;
use App\Models\Ingredient;
use App\Services\Ingredients\IngredientSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class IngredientController extends Controller
{
    public function index(IndexIngredientsRequest $request, IngredientSearch $search): JsonResponse
    {
        return $this->page($request, $search->paginate($request->filters(), activeOnly: true));
    }

    public function show(Request $request, Ingredient $ingredient): JsonResponse
    {
        Gate::authorize('view', $ingredient);

        $ingredient->load(['aliases', 'nutrition', 'sources']);

        return response()->json([
            'data' => (new IngredientDetailResource($ingredient))->resolve($request),
        ]);
    }

    /**
     * @param  LengthAwarePaginator<int, Ingredient>  $page
     */
    protected function page(Request $request, LengthAwarePaginator $page): JsonResponse
    {
        return response()->json([
            'data' => [
                'items' => IngredientResource::collection($page->items())->resolve($request),
                'pagination' => [
                    'page' => $page->currentPage(),
                    'per_page' => $page->perPage(),
                    'total' => $page->total(),
                    'last_page' => $page->lastPage(),
                ],
            ],
        ]);
    }
}
