<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexRecipeTagsRequest;
use App\Http\Resources\RecipeTagResource;
use App\Models\RecipeTag;
use App\Services\Recipes\RecipeTagResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class RecipeTagController extends Controller
{
    public function index(IndexRecipeTagsRequest $request, RecipeTagResolver $resolver): JsonResponse
    {
        $search = $request->validated('q');
        $limit = (int) ($request->validated('limit') ?? IndexRecipeTagsRequest::DEFAULT_LIMIT);

        $query = RecipeTag::query();

        if (is_string($search) && trim($search) !== '') {
            $trimmed = trim($search);
            $escaped = addcslashes($trimmed, '\\%_');
            $slugPart = $resolver->toSlug($trimmed);

            $query->where(function (Builder $builder) use ($escaped, $slugPart): void {
                $builder->where('name', 'ilike', "%{$escaped}%");

                if ($slugPart !== '') {
                    $builder->orWhere('slug', 'like', '%'.addcslashes($slugPart, '\\%_').'%');
                }
            });
        }

        $tags = $query
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return response()->json([
            'data' => [
                'items' => RecipeTagResource::collection($tags)->resolve($request),
            ],
        ]);
    }
}
