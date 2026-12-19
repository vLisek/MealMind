<?php

namespace App\Services\Recipes;

use finfo;
use Illuminate\Http\UploadedFile;

/**
 * Inspects actual uploaded image bytes via `finfo` and `getimagesize()` without
 * trusting client-supplied filenames, extensions or MIME headers.
 */
final class RecipeImageInspector
{
    /**
     * @var array<string, array{image_type: int, extension: string}>
     */
    private const MIME_MAP = [
        'image/jpeg' => ['image_type' => IMAGETYPE_JPEG, 'extension' => 'jpg'],
        'image/png' => ['image_type' => IMAGETYPE_PNG, 'extension' => 'png'],
        'image/webp' => ['image_type' => IMAGETYPE_WEBP, 'extension' => 'webp'],
    ];

    /**
     * @return array{image: ValidatedRecipeImage|null, error: string|null}
     */
    public function inspect(UploadedFile $file): array
    {
        if (! $file->isValid()) {
            $error = in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'The image file must not exceed 5 MB.'
                : 'The image failed to upload.';

            return ['image' => null, 'error' => $error];
        }

        $realPath = $file->getRealPath();

        if ($realPath === false || ! is_file($realPath) || ! is_readable($realPath)) {
            return ['image' => null, 'error' => 'The uploaded image file is unreadable.'];
        }

        $sizeBytes = filesize($realPath);
        $maxBytes = (int) config('recipes.image.max_size_bytes', 5_242_880);

        if ($sizeBytes === false || $sizeBytes < 1) {
            return ['image' => null, 'error' => 'The image file must not be empty.'];
        }

        if ($sizeBytes > $maxBytes) {
            return ['image' => null, 'error' => 'The image file must not exceed 5 MB.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($realPath);
        $allowedMimes = config('recipes.image.allowed_mime_types', array_keys(self::MIME_MAP));

        if (! is_string($detectedMime)
            || ! in_array($detectedMime, $allowedMimes, true)
            || ! isset(self::MIME_MAP[$detectedMime])) {
            return ['image' => null, 'error' => 'The image must be a valid JPEG, PNG or WebP file.'];
        }

        $info = @getimagesize($realPath);

        if (! is_array($info) || ! isset($info[0], $info[1], $info[2])) {
            return ['image' => null, 'error' => 'The file is not a valid image.'];
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $imageType = (int) $info[2];

        if ($imageType !== self::MIME_MAP[$detectedMime]['image_type']) {
            return ['image' => null, 'error' => 'The image content does not match a supported JPEG, PNG or WebP format.'];
        }

        $minWidth = (int) config('recipes.image.min_width', 100);
        $minHeight = (int) config('recipes.image.min_height', 100);
        $maxWidth = (int) config('recipes.image.max_width', 4096);
        $maxHeight = (int) config('recipes.image.max_height', 4096);

        if ($width < $minWidth || $height < $minHeight || $width > $maxWidth || $height > $maxHeight) {
            return [
                'image' => null,
                'error' => "The image dimensions must be between {$minWidth}x{$minHeight} and {$maxWidth}x{$maxHeight} pixels.",
            ];
        }

        return [
            'image' => new ValidatedRecipeImage(
                mimeType: $detectedMime,
                extension: self::MIME_MAP[$detectedMime]['extension'],
                sizeBytes: $sizeBytes,
                width: $width,
                height: $height,
            ),
            'error' => null,
        ];
    }
}
