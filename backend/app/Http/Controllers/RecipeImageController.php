<?php

namespace App\Http\Controllers;

use App\Enums\RecipeVisibility;
use App\Http\Requests\StoreRecipeImageRequest;
use App\Http\Resources\RecipeImageResource;
use App\Models\Recipe;
use App\Services\Recipes\ReadSnapshot;
use App\Services\Recipes\RecipeImageService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class RecipeImageController extends Controller
{
    public function show(
        Request $request,
        int $recipe,
        RecipeImageService $images,
        ReadSnapshot $snapshot,
    ): Response {
        $loaded = $snapshot->run(function () use ($request, $recipe): Recipe {
            $record = Recipe::query()->findOrFail($recipe);
            // Authorization MUST run before checking image existence or ETag/304,
            // and on the exact same snapshot as the `image` relation read.
            Gate::forUser($request->user())->authorize('view', $record);
            $record->load('image');

            return $record;
        });

        $image = $loaded->image;

        if ($image === null) {
            abort(404);
        }

        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk($image->disk);

        if (! $disk->exists($image->path)) {
            abort(404);
        }

        $headers = [
            'Content-Type' => $image->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Vary' => 'Authorization',
        ];

        if ($loaded->visibility === RecipeVisibility::Public) {
            $etag = $images->etagFor($image);
            $headers['Cache-Control'] = 'no-cache';
            $headers['ETag'] = $etag;

            $ifNoneMatch = $request->headers->get('If-None-Match');

            if (is_string($ifNoneMatch) && $images->matchesIfNoneMatch($ifNoneMatch, $etag)) {
                return response('', 304, $headers);
            }
        } else {
            $headers['Cache-Control'] = 'private, no-store';
        }

        return $disk->response($image->path, null, $headers, 'inline');
    }

    public function store(
        StoreRecipeImageRequest $request,
        Recipe $recipe,
        RecipeImageService $images,
    ): JsonResponse {
        $saved = $images->replace($recipe, $request->imageFile(), $request->imageMeta());

        return response()->json([
            'data' => (new RecipeImageResource($saved))->resolve($request),
        ])->header('Cache-Control', 'no-store');
    }

    public function destroy(Recipe $recipe, RecipeImageService $images): JsonResponse
    {
        Gate::authorize('manageImage', $recipe);

        $images->delete($recipe);

        return response()->json([
            'data' => ['success' => true],
        ])->header('Cache-Control', 'no-store');
    }
}
