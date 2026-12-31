<?php

namespace App\Services\ThemealDb;

use App\Exceptions\TheMealDbException;

/**
 * One validated TheMealDB record. Everything coming from the API is untrusted:
 * only the listed fields are read, control characters are removed, lengths are
 * bounded and URLs must be plain http(s).
 *
 * The minimum for a usable recipe is a numeric id, a title, at least one named
 * ingredient and at least one instruction step.
 */
final readonly class MealData
{
    public const MAX_INGREDIENT_SLOTS = 20;

    private const MAX_TITLE_LENGTH = 255;

    private const MAX_NAME_LENGTH = 255;

    private const MAX_MEASURE_LENGTH = 255;

    private const MAX_STEP_LENGTH = 2000;

    private const MAX_STEPS = 100;

    private const MAX_INSTRUCTIONS_LENGTH = 100_000;

    private const MAX_TAGS = 10;

    private const MAX_TAG_LENGTH = 50;

    /**
     * @param  list<string>  $steps
     * @param  list<array{name: string, measure: ?string}>  $ingredients
     * @param  list<string>  $tags
     */
    public function __construct(
        public string $externalId,
        public string $title,
        public ?string $category,
        public ?string $area,
        public array $steps,
        public array $ingredients,
        public array $tags,
        public ?string $imageUrl,
        public ?string $sourceUrl,
        public ?string $youtubeUrl,
        public bool $creativeCommons,
    ) {}

    public static function fromArray(mixed $meal): self
    {
        if (! is_array($meal)) {
            throw TheMealDbException::invalidData('A recipe record is not an object.');
        }

        $id = self::text($meal['idMeal'] ?? null, 20);

        if ($id === null || preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1) {
            throw TheMealDbException::invalidData('A recipe record has no valid identifier.');
        }

        $title = self::text($meal['strMeal'] ?? null, self::MAX_TITLE_LENGTH);

        if ($title === null) {
            throw TheMealDbException::invalidData("Recipe {$id} has no valid title.");
        }

        $ingredients = [];

        for ($slot = 1; $slot <= self::MAX_INGREDIENT_SLOTS; $slot++) {
            $rawName = $meal["strIngredient{$slot}"] ?? null;
            $rawMeasure = $meal["strMeasure{$slot}"] ?? null;
            $name = self::text($rawName, self::MAX_NAME_LENGTH);

            if ($name === null) {
                // Unused slots are empty. Skipping anything else would change
                // the recipe without a trace, so the record is rejected.
                if (self::isBlank($rawName) && self::isBlank($rawMeasure)) {
                    continue;
                }

                throw TheMealDbException::invalidData("Recipe {$id} has an unreadable ingredient.");
            }

            $ingredients[] = [
                'name' => $name,
                'measure' => self::text($rawMeasure, self::MAX_MEASURE_LENGTH),
            ];
        }

        if ($ingredients === []) {
            throw TheMealDbException::invalidData("Recipe {$id} has no ingredients.");
        }

        $steps = self::steps($meal['strInstructions'] ?? null);

        if ($steps === []) {
            throw TheMealDbException::invalidData("Recipe {$id} has no instructions.");
        }

        return new self(
            externalId: $id,
            title: $title,
            category: self::text($meal['strCategory'] ?? null, 100),
            area: self::text($meal['strArea'] ?? null, 100),
            steps: $steps,
            ingredients: $ingredients,
            tags: self::tags($meal['strTags'] ?? null),
            imageUrl: self::url($meal['strMealThumb'] ?? null),
            sourceUrl: self::url($meal['strSource'] ?? null),
            youtubeUrl: self::url($meal['strYoutube'] ?? null),
            creativeCommons: strcasecmp((string) self::text($meal['strCreativeCommonsConfirmed'] ?? null, 10), 'yes') === 0,
        );
    }

    /**
     * A single line of text, or null when empty, not a string or too long.
     */
    private static function text(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return null;
        }

        $value = preg_replace('/[\x00-\x1F\x7F\s\p{Z}]+/u', ' ', $value) ?? '';
        $value = trim($value, ' ');

        return $value === '' || mb_strlen($value) > $maxLength ? null : $value;
    }

    private static function isBlank(mixed $value): bool
    {
        return $value === null
            || (is_string($value) && preg_match('/\A[\x00-\x1F\x7F\s\p{Z}]*\z/u', $value) === 1);
    }

    private static function url(mixed $value): ?string
    {
        $url = self::text($value, 2000);

        if ($url === null || preg_match('~\Ahttps?://[^\s"<>]+\z~i', $url) !== 1) {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) === false ? null : $url;
    }

    /**
     * Splits the instruction text into ordered steps no longer than the limit
     * of the recipe editor, so that an imported copy stays editable.
     *
     * @return list<string>
     */
    private static function steps(mixed $value): array
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > self::MAX_INSTRUCTIONS_LENGTH) {
            return [];
        }

        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
        $parts = [];

        foreach (preg_split('/\R+/u', $value) ?: [] as $line) {
            $line = preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $line) ?? '';

            // Headings that only number the next paragraph ("step 1", "2.").
            if ($line === '' || preg_match('/\A(?:step\s*)?\d{1,2}\s*[.):]?\z/i', $line) === 1) {
                continue;
            }

            array_push($parts, ...self::chunks($line));
        }

        // Very fragmented texts are merged back to fit the step count limit.
        if (count($parts) > self::MAX_STEPS) {
            $parts = self::chunks(implode(' ', $parts));
        }

        return array_slice($parts, 0, self::MAX_STEPS);
    }

    /**
     * Cuts long text at a sentence end, else at a space, else hard.
     *
     * @return list<string>
     */
    private static function chunks(string $text): array
    {
        $chunks = [];

        while (mb_strlen($text) > self::MAX_STEP_LENGTH) {
            $window = mb_substr($text, 0, self::MAX_STEP_LENGTH);
            $sentence = mb_strrpos($window, '. ');
            $space = mb_strrpos($window, ' ');
            $cut = match (true) {
                $sentence !== false && $sentence > 0 => $sentence + 1,
                $space !== false && $space > 0 => $space,
                default => self::MAX_STEP_LENGTH,
            };

            $chunks[] = rtrim(mb_substr($text, 0, $cut));
            $text = ltrim(mb_substr($text, $cut));
        }

        if ($text !== '') {
            $chunks[] = $text;
        }

        return $chunks;
    }

    /**
     * @return list<string>
     */
    private static function tags(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        $tags = [];

        foreach (explode(',', $value) as $tag) {
            $tag = self::text($tag, self::MAX_TAG_LENGTH);

            if ($tag !== null) {
                $tags[mb_strtolower($tag)] ??= $tag;
            }
        }

        return array_slice(array_values($tags), 0, self::MAX_TAGS);
    }
}
