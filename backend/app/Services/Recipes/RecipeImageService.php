<?php

namespace App\Services\Recipes;

use App\Models\Recipe;
use App\Models\RecipeImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Manages recipe image files in Laravel Storage alongside `recipe_images` rows.
 *
 * Concurrency and failure-safety rules:
 * - Every write/delete locks the parent `recipes` row first, serializing
 *   concurrent replace/delete/recipe-delete operations.
 * - On replace, the new file is written under a fresh UUID path before touching
 *   the DB; if DB persistence fails, the new file is removed and the previous
 *   image stays intact. The old file is deleted only after DB commit succeeds.
 */
final class RecipeImageService
{
    public function replace(Recipe $recipe, UploadedFile $file, ValidatedRecipeImage $meta): RecipeImage
    {
        $diskName = (string) config('recipes.image.disk', 'recipe_images');
        $disk = Storage::disk($diskName);
        $newPath = 'recipes/'.Str::uuid()->toString().'.'.$meta->extension;

        $stream = fopen((string) $file->getRealPath(), 'rb');

        if ($stream === false) {
            throw new RuntimeException('Unable to open uploaded image stream.');
        }

        try {
            $written = $disk->writeStream($newPath, $stream);

            if ($written === false) {
                throw new RuntimeException('Unable to write recipe image to storage.');
            }
        } finally {
            fclose($stream);
        }

        try {
            /** @var array{image: RecipeImage, previous: array{disk: string, path: string}|null} $result */
            $result = DB::transaction(function () use ($recipe, $diskName, $newPath, $meta): array {
                $lockedRecipe = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
                $existing = RecipeImage::query()
                    ->where('recipe_id', $lockedRecipe->id)
                    ->lockForUpdate()
                    ->first();

                $previous = null;

                if ($existing !== null) {
                    $previous = [
                        'disk' => $existing->disk,
                        'path' => $existing->path,
                    ];

                    $existing->fill([
                        'disk' => $diskName,
                        'path' => $newPath,
                        'mime_type' => $meta->mimeType,
                        'size_bytes' => $meta->sizeBytes,
                        'width' => $meta->width,
                        'height' => $meta->height,
                        'source_url' => null,
                        'license' => null,
                        'attribution' => null,
                    ]);
                    $existing->save();
                    $saved = $existing->refresh();
                } else {
                    $created = new RecipeImage([
                        'disk' => $diskName,
                        'path' => $newPath,
                        'mime_type' => $meta->mimeType,
                        'size_bytes' => $meta->sizeBytes,
                        'width' => $meta->width,
                        'height' => $meta->height,
                    ]);
                    $created->recipe_id = $lockedRecipe->id;
                    $created->save();
                    $saved = $created->refresh();
                }

                $lockedRecipe->touch();

                return ['image' => $saved, 'previous' => $previous];
            });
        } catch (Throwable $e) {
            $this->deleteFileQuietly($diskName, $newPath);

            throw $e;
        }

        $previous = $result['previous'];

        if ($previous !== null && ($previous['disk'] !== $diskName || $previous['path'] !== $newPath)) {
            $this->deleteFileQuietly($previous['disk'], $previous['path']);
        }

        return $result['image'];
    }

    /**
     * Removes the recipe's image record and physical file. Idempotent when the
     * recipe currently has no image.
     */
    public function delete(Recipe $recipe): void
    {
        /** @var array{disk: string, path: string}|null $removed */
        $removed = DB::transaction(function () use ($recipe): ?array {
            $lockedRecipe = Recipe::query()->lockForUpdate()->findOrFail($recipe->id);
            $existing = RecipeImage::query()
                ->where('recipe_id', $lockedRecipe->id)
                ->lockForUpdate()
                ->first();

            if ($existing === null) {
                return null;
            }

            $file = [
                'disk' => $existing->disk,
                'path' => $existing->path,
            ];

            $existing->delete();
            $lockedRecipe->touch();

            return $file;
        });

        if ($removed !== null) {
            $this->deleteFileQuietly($removed['disk'], $removed['path']);
        }
    }

    public function deleteFileQuietly(string $disk, string $path): void
    {
        try {
            $storage = Storage::disk($disk);

            if ($storage->exists($path)) {
                $storage->delete($path);
            }
        } catch (Throwable $e) {
            Log::warning('Failed to clean up obsolete recipe image file.', [
                'disk' => $disk,
                'exception_type' => $e::class,
            ]);
        }
    }

    public function etagFor(RecipeImage $image): string
    {
        $hash = sha1(implode('|', [
            $image->disk,
            $image->path,
            (string) $image->size_bytes,
            (string) ($image->updated_at?->getTimestamp() ?? 0),
        ]));

        return "\"{$hash}\"";
    }

    public function matchesIfNoneMatch(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            $trimmed = trim($candidate);

            if ($trimmed === '*' || $trimmed === $etag || $trimmed === 'W/'.$etag) {
                return true;
            }
        }

        return false;
    }
}
