<?php

namespace App\Services\ThemealDb;

use App\Models\Recipe;
use App\Services\Recipes\RecipeImageInspector;
use App\Services\Recipes\RecipeImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Downloads the picture of a catalog recipe into the private image disk (#52).
 *
 * Only https URLs of the TheMealDB media directory are fetched, redirects are
 * not followed, the download stops above the size limit and the content must
 * pass the same inspection as a user upload. A picture that cannot be stored
 * never fails the recipe import.
 */
class RecipeImageImporter
{
    public const ATTRIBUTION = 'TheMealDB (https://www.themealdb.com/)';

    private const HOSTS = ['www.themealdb.com', 'themealdb.com'];

    private const PATH_PATTERN = '~\A/images/media/meals/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp)\z~i';

    public function __construct(
        private readonly RecipeImageInspector $inspector,
        private readonly RecipeImageService $images,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('services.themealdb.import_images');
    }

    /**
     * Stores the picture named in the recipe's source metadata. Without
     * `$replace` a recipe that already has a picture is left alone.
     *
     * @return bool whether the recipe has a picture afterwards
     */
    public function attach(Recipe $recipe, bool $replace = false): bool
    {
        $hasImage = $recipe->image()->exists();

        if (! $this->enabled() || ($hasImage && ! $replace)) {
            return $hasImage;
        }

        $url = $recipe->source_metadata['image_url'] ?? null;

        if (! is_string($url) || ! $this->isAllowed($url)) {
            return $hasImage;
        }

        $temporary = tempnam(sys_get_temp_dir(), 'mealdb');

        try {
            $this->download($url, $temporary);

            $file = new UploadedFile($temporary, 'themealdb', null, null, true);
            $inspected = $this->inspector->inspect($file);

            if ($inspected['image'] === null) {
                throw new RuntimeException($inspected['error'] ?? 'Invalid image.');
            }

            $this->images->replace($recipe, $file, $inspected['image'], [
                'source_url' => $url,
                // Only an explicit confirmation of the source counts as a licence.
                'license' => ($recipe->source_metadata['creative_commons'] ?? false) === true
                    ? 'Creative Commons (declared by TheMealDB)'
                    : null,
                'attribution' => self::ATTRIBUTION,
            ]);

            return true;
        } catch (Throwable $e) {
            Log::warning('TheMealDB image was not stored.', [
                'recipe_id' => $recipe->id,
                'exception_type' => $e::class,
            ]);

            return $hasImage;
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function isAllowed(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && in_array($parts['host'] ?? null, self::HOSTS, true)
            && ! isset($parts['port'], $parts['user'])
            && array_diff(array_keys($parts), ['scheme', 'host', 'path']) === []
            && preg_match(self::PATH_PATTERN, $parts['path'] ?? '') === 1;
    }

    private function download(string $url, string $target): void
    {
        $limit = (int) config('recipes.image.max_size_bytes', 5_242_880);

        $transfer = new TransferLimit($limit);

        $response = Http::connectTimeout((int) config('services.themealdb.connect_timeout'))
            ->timeout((int) config('services.themealdb.timeout'))
            ->withOptions(['allow_redirects' => false] + $transfer->options())
            ->get($url);

        if ($response->status() !== 200) {
            throw new RuntimeException("Unexpected HTTP {$response->status()}.");
        }

        $body = $response->toPsrResponse()->getBody();
        $handle = fopen($target, 'wb');
        $written = 0;

        try {
            while (! $body->eof()) {
                $chunk = $body->read(65_536);
                $written += strlen($chunk);

                if ($written > $limit) {
                    throw new RuntimeException('The image is too large.');
                }

                fwrite($handle, $chunk);
            }
        } finally {
            fclose($handle);
        }

        clearstatcache(true, $target);
    }
}
