<?php

namespace App\Http\Controllers;

use App\Enums\RecipeVisibility;
use App\Http\Requests\IndexPublicRecipeTagsRequest;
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
        $limit = (int) ($request->validated('limit') ?? IndexRecipeTagsRequest::DEFAULT_LIMIT);
        $query = RecipeTag::query();

        $this->applySearch($query, $request->validated('q'), $resolver);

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

    public function publicIndex(IndexPublicRecipeTagsRequest $request, RecipeTagResolver $resolver): JsonResponse
    {
        $limit = (int) ($request->validated('limit') ?? IndexPublicRecipeTagsRequest::DEFAULT_LIMIT);

        $query = RecipeTag::query()->whereHas('recipes', static function (Builder $recipes): void {
            $recipes->where('visibility', RecipeVisibility::Public->value);
        });

        $this->applySearch($query, $request->validated('q'), $resolver);

        $tags = $query
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        return response()->json([
            'data' => [
                'items' => RecipeTagResource::collection($tags)->resolve($request),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * @param  Builder<RecipeTag>  $query
     */
    private function applySearch(Builder $query, mixed $search, RecipeTagResolver $resolver): void
    {
        if (! is_string($search) || trim($search) === '') {
            return;
        }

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
}
