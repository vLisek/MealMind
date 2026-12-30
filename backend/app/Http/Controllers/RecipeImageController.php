<?php

namespace App\Http\Controllers;

use App\Enums\RecipeVisibility;
use App\Http\Requests\StoreRecipeImageRequest;
use App\Http\Resources\RecipeImageResource;
use App\Models\Recipe;
use App\Models\RecipeImage;
use App\Services\Recipes\ReadSnapshot;
use App\Services\Recipes\RecipeImageService;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\Response;

class RecipeImageController extends Controller
{
    private const MAX_READ_ATTEMPTS = 2;

    public function show(
        Request $request,
        int $recipe,
        RecipeImageService $images,
        ReadSnapshot $snapshot,
    ): Response {
        $previousFileKey = null;

        for ($attempt = 1; $attempt <= self::MAX_READ_ATTEMPTS; $attempt++) {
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

            $fileKey = $image->disk.':'.$image->path;

            if ($previousFileKey !== null && $fileKey === $previousFileKey) {
                abort(404);
            }

            /** @var FilesystemAdapter $disk */
            $disk = Storage::disk($image->disk);
            $stream = $this->openStream($disk, $image->path);

            if ($stream === null) {
                $previousFileKey = $fileKey;

                continue;
            }

            return $this->buildImageResponse($request, $loaded, $image, $stream, $images);
        }

        abort(404);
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

    /**
     * Opens the underlying file handle before sending response headers so a
     * concurrent unlink cannot interrupt a `200` stream mid-flight.
     *
     * @return resource|null
     */
    private function openStream(FilesystemAdapter $disk, string $path)
    {
        try {
            $stream = $disk->readStream($path);
        } catch (FilesystemException) {
            return null;
        }

        return is_resource($stream) ? $stream : null;
    }

    /**
     * @param  resource  $stream
     */
    private function buildImageResponse(
        Request $request,
        Recipe $recipe,
        RecipeImage $image,
        mixed $stream,
        RecipeImageService $images,
    ): Response {
        $headers = [
            'Content-Type' => $image->mime_type,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Vary' => 'Authorization',
        ];

        if ($recipe->visibility === RecipeVisibility::Public) {
            $etag = $images->etagFor($image);
            $headers['Cache-Control'] = 'no-cache';
            $headers['ETag'] = $etag;

            $ifNoneMatch = $request->headers->get('If-None-Match');

            if (is_string($ifNoneMatch) && $images->matchesIfNoneMatch($ifNoneMatch, $etag)) {
                $this->closeStream($stream);

                return response('', 304, $headers);
            }
        } else {
            $headers['Cache-Control'] = 'private, no-store';
        }

        $stat = fstat($stream);
        $contentLength = is_array($stat) && isset($stat['size'])
            ? (int) $stat['size']
            : $image->size_bytes;
        $headers['Content-Length'] = (string) $contentLength;

        if ($request->isMethod('HEAD')) {
            $this->closeStream($stream);

            return response('', 200, $headers);
        }

        return response()->stream(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                $this->closeStream($stream);
            }
        }, 200, $headers);
    }

    /**
     * @param  resource  $stream
     */
    private function closeStream(mixed $stream): void
    {
        if (is_resource($stream)) {
            fclose($stream);
        }
    }
}
