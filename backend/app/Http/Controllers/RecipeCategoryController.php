<?php

namespace App\Http\Controllers;

use App\Http\Resources\RecipeCategoryResource;
use App\Models\RecipeCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecipeCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categories = RecipeCategory::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'items' => RecipeCategoryResource::collection($categories)->resolve($request),
            ],
        ]);
    }
}
