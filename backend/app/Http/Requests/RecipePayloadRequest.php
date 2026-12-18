<?php

namespace App\Http\Requests;

use App\Enums\RecipeVisibility;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Models\Ingredient;
use App\Models\Recipe;
use App\Models\RecipeCategory;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use App\Services\Ingredients\DecimalParser;
use App\Services\Recipes\RecipeTagResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use stdClass;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Validates the raw JSON body of creating and updating a user recipe (#47).
 *
 * Raw JSON is decoded directly so omitted fields, `null` and `""` stay distinct.
 * Ownership/provenance/normalized fields are rejected as unknown fields (422).
 *
 * When updating an existing recipe, inactive ingredients/units or off-catalog
 * descriptive rows may ONLY be preserved when referencing an existing row of
 * that recipe by its `id` (without duplicating `id`). New rows always require
 * an active catalog ingredient, an active unit and a positive decimal quantity.
 */
abstract class RecipePayloadRequest extends FormRequest
{
    public const MAX_TITLE_LENGTH = 255;

    public const MAX_DESCRIPTION_LENGTH = 5000;

    public const MAX_PREPARATION_TIME_MINUTES = 10_080;

    public const MIN_SERVINGS = 1;

    public const MAX_SERVINGS = 100;

    public const MAX_TAGS = 10;

    public const MAX_INGREDIENTS = 100;

    public const MAX_STEPS = 100;

    public const MAX_STEP_INSTRUCTION_LENGTH = 2000;

    public const MAX_INGREDIENT_NOTES_LENGTH = 500;

    private const ALLOWED_FIELDS = [
        'title',
        'description',
        'preparation_time_minutes',
        'servings',
        'category_id',
        'visibility',
        'tags',
        'ingredients',
        'steps',
    ];

    private const INGREDIENT_FIELDS_CREATE = [
        'ingredient_id',
        'unit_id',
        'quantity',
        'notes',
    ];

    private const INGREDIENT_FIELDS_UPDATE = [
        'id',
        'ingredient_id',
        'unit_id',
        'quantity',
        'notes',
        'source_ingredient_name',
        'source_quantity_text',
    ];

    /** @var array<string, mixed> */
    private array $payload = [];

    private Validator $errors;

    abstract protected function isCreate(): bool;

    protected function existingRecipe(): ?Recipe
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->errors = $validator;
            $this->payload = [];
            $this->validateBody();
        });
    }

    /**
     * Validated payload containing only fields present in the request.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    private function validateBody(): void
    {
        $content = trim($this->getContent());

        if ($content !== '' && ! $this->isJson()) {
            $this->fail('body', 'The request body must be a JSON object.');

            return;
        }

        $body = $content === '' ? new stdClass : json_decode($content, false);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new BadRequestHttpException('The request body contains invalid JSON.');
        }

        if (! $body instanceof stdClass) {
            $this->fail('body', 'The request body must be a JSON object.');

            return;
        }

        $fields = get_object_vars($body);
        $this->rejectUnknown($fields, self::ALLOWED_FIELDS, '');

        if ($this->isCreate()) {
            foreach (['title', 'servings', 'ingredients', 'steps'] as $required) {
                if (! array_key_exists($required, $fields)) {
                    $this->fail($required, "The {$required} field is required.");
                }
            }
        }

        if (array_key_exists('title', $fields)) {
            $this->validateTitle($fields['title']);
        }

        if (array_key_exists('description', $fields)) {
            $this->validateDescription($fields['description']);
        }

        if (array_key_exists('preparation_time_minutes', $fields)) {
            $this->validatePreparationTime($fields['preparation_time_minutes']);
        }

        if (array_key_exists('servings', $fields)) {
            $this->validateServings($fields['servings']);
        }

        if (array_key_exists('category_id', $fields)) {
            $this->validateCategory($fields['category_id']);
        }

        if (array_key_exists('visibility', $fields)) {
            $this->validateVisibility($fields['visibility']);
        }

        if (array_key_exists('tags', $fields)) {
            $this->validateTags($fields['tags']);
        }

        if (array_key_exists('ingredients', $fields)) {
            $this->validateIngredients($fields['ingredients']);
        }

        if (array_key_exists('steps', $fields)) {
            $this->validateSteps($fields['steps']);
        }
    }

    private function validateTitle(mixed $value): void
    {
        if (! is_string($value)) {
            $this->fail('title', 'The title field must be a string.');

            return;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            $this->fail('title', 'The title field contains invalid control characters.');

            return;
        }

        $trimmed = $this->trimUnicode($value);

        if ($trimmed === '') {
            $this->fail('title', 'The title field must not be empty.');

            return;
        }

        if (mb_strlen($trimmed) > self::MAX_TITLE_LENGTH) {
            $this->fail('title', 'The title field must not be greater than '.self::MAX_TITLE_LENGTH.' characters.');

            return;
        }

        $this->payload['title'] = $trimmed;
    }

    private function validateDescription(mixed $value): void
    {
        if ($value === null) {
            $this->payload['description'] = null;

            return;
        }

        if (! is_string($value)) {
            $this->fail('description', 'The description field must be a string or null.');

            return;
        }

        if ($this->hasDisallowedMultilineControlChars($value)) {
            $this->fail('description', 'The description field contains invalid control characters.');

            return;
        }

        $trimmed = $this->trimUnicode($value);

        if (mb_strlen($trimmed) > self::MAX_DESCRIPTION_LENGTH) {
            $this->fail(
                'description',
                'The description field must not be greater than '.self::MAX_DESCRIPTION_LENGTH.' characters.',
            );

            return;
        }

        $this->payload['description'] = $trimmed === '' ? null : $trimmed;
    }

    private function validatePreparationTime(mixed $value): void
    {
        if ($value === null) {
            $this->payload['preparation_time_minutes'] = null;

            return;
        }

        if (! is_int($value)) {
            $this->fail('preparation_time_minutes', 'The preparation_time_minutes field must be an integer or null.');

            return;
        }

        if ($value < 0 || $value > self::MAX_PREPARATION_TIME_MINUTES) {
            $this->fail(
                'preparation_time_minutes',
                'The preparation_time_minutes field must be between 0 and '.self::MAX_PREPARATION_TIME_MINUTES.'.',
            );

            return;
        }

        $this->payload['preparation_time_minutes'] = $value;
    }

    private function validateServings(mixed $value): void
    {
        if (! is_int($value)) {
            $this->fail('servings', 'The servings field must be an integer.');

            return;
        }

        if ($value < self::MIN_SERVINGS || $value > self::MAX_SERVINGS) {
            $this->fail(
                'servings',
                'The servings field must be between '.self::MIN_SERVINGS.' and '.self::MAX_SERVINGS.'.',
            );

            return;
        }

        $this->payload['servings'] = $value;
    }

    private function validateCategory(mixed $value): void
    {
        if ($value === null) {
            $this->payload['category_id'] = null;

            return;
        }

        if (! is_int($value) || $value < 1) {
            $this->fail('category_id', 'The category_id field must be a positive integer or null.');

            return;
        }

        if (! RecipeCategory::query()->whereKey($value)->exists()) {
            $this->fail('category_id', 'The selected category_id is invalid.');

            return;
        }

        $this->payload['category_id'] = $value;
    }

    private function validateVisibility(mixed $value): void
    {
        if (! is_string($value) || ! in_array($value, RecipeVisibility::values(), true)) {
            $this->fail('visibility', 'The selected visibility is invalid.');

            return;
        }

        $this->payload['visibility'] = $value;
    }

    private function validateTags(mixed $value): void
    {
        if (! is_array($value)) {
            $this->fail('tags', 'The tags field must be an array.');

            return;
        }

        if (count($value) > self::MAX_TAGS) {
            $this->fail('tags', 'The tags field must not have more than '.self::MAX_TAGS.' items.');

            return;
        }

        $resolver = app(RecipeTagResolver::class);
        $tags = [];
        $seenSlugs = [];

        foreach ($value as $index => $rawTag) {
            $key = "tags.{$index}";

            if (! is_string($rawTag)) {
                $this->fail($key, "The {$key} field must be a string.");

                continue;
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $rawTag) === 1) {
                $this->fail($key, "The {$key} field contains invalid control characters.");

                continue;
            }

            $name = $this->trimUnicode($rawTag);

            if ($name === '') {
                $this->fail($key, "The {$key} field must not be empty.");

                continue;
            }

            if (mb_strlen($name) > RecipeTagResolver::MAX_NAME_LENGTH) {
                $this->fail(
                    $key,
                    "The {$key} field must not be greater than ".RecipeTagResolver::MAX_NAME_LENGTH.' characters.',
                );

                continue;
            }

            $slug = $resolver->toSlug($name);

            if ($slug === '') {
                $this->fail($key, "The {$key} field must contain at least one letter or digit.");

                continue;
            }

            if (mb_strlen($slug) > RecipeTagResolver::MAX_SLUG_LENGTH) {
                $this->fail($key, "The {$key} field produces a slug that is too long.");

                continue;
            }

            if (isset($seenSlugs[$slug])) {
                $this->fail($key, "The {$key} field duplicates another tag.");

                continue;
            }

            $seenSlugs[$slug] = true;
            $tags[] = ['name' => $name, 'slug' => $slug];
        }

        $this->payload['tags'] = $tags;
    }

    private function validateIngredients(mixed $value): void
    {
        if (! is_array($value)) {
            $this->fail('ingredients', 'The ingredients field must be an array.');

            return;
        }

        if ($value === []) {
            $this->fail('ingredients', 'The ingredients field must contain at least one item.');

            return;
        }

        if (count($value) > self::MAX_INGREDIENTS) {
            $this->fail(
                'ingredients',
                'The ingredients field must not have more than '.self::MAX_INGREDIENTS.' items.',
            );

            return;
        }

        /** @var array<int, RecipeIngredient> $existingById */
        $existingById = [];

        if (! $this->isCreate() && $this->existingRecipe() !== null) {
            $existingById = $this->existingRecipe()
                ->ingredients()
                ->get()
                ->keyBy('id')
                ->all();
        }

        // Collect all referenced IDs up front to validate in two bulk queries (no N+1).
        $ingredientIds = [];
        $unitIds = [];

        foreach ($value as $item) {
            if (! $item instanceof stdClass) {
                continue;
            }

            $fields = get_object_vars($item);

            if (isset($fields['ingredient_id']) && is_int($fields['ingredient_id']) && $fields['ingredient_id'] > 0) {
                $ingredientIds[$fields['ingredient_id']] = true;
            }

            if (isset($fields['unit_id']) && is_int($fields['unit_id']) && $fields['unit_id'] > 0) {
                $unitIds[$fields['unit_id']] = true;
            }
        }

        $ingredientsMap = $ingredientIds === []
            ? []
            : Ingredient::query()
                ->whereIn('id', array_keys($ingredientIds))
                ->get(['id', 'is_active'])
                ->keyBy('id')
                ->all();

        $unitsMap = $unitIds === []
            ? []
            : Unit::query()
                ->whereIn('id', array_keys($unitIds))
                ->get(['id', 'is_active'])
                ->keyBy('id')
                ->all();

        $allowedFields = $this->isCreate() ? self::INGREDIENT_FIELDS_CREATE : self::INGREDIENT_FIELDS_UPDATE;
        $parser = app(DecimalParser::class);
        $usedExistingIds = [];
        $validatedRows = [];

        foreach ($value as $index => $item) {
            $key = "ingredients.{$index}";

            if (! $item instanceof stdClass) {
                $this->fail($key, "The {$key} field must be an object.");

                continue;
            }

            $fields = get_object_vars($item);
            $this->rejectUnknown($fields, $allowedFields, "{$key}.");

            $existingRow = null;

            if (! $this->isCreate() && array_key_exists('id', $fields) && $fields['id'] !== null) {
                if (! is_int($fields['id']) || ! isset($existingById[$fields['id']])) {
                    $this->fail("{$key}.id", "The selected {$key}.id is invalid.");

                    continue;
                }

                if (isset($usedExistingIds[$fields['id']])) {
                    $this->fail("{$key}.id", "The {$key}.id field duplicates another ingredient.");

                    continue;
                }

                $usedExistingIds[$fields['id']] = true;
                $existingRow = $existingById[$fields['id']];
            }

            $row = $existingRow === null
                ? $this->validateNewIngredientRow($fields, $key, $ingredientsMap, $unitsMap, $parser)
                : $this->validateExistingIngredientRow($fields, $key, $existingRow, $ingredientsMap, $unitsMap, $parser);

            if ($row !== null) {
                $validatedRows[] = $row;
            }
        }

        $this->payload['ingredients'] = $validatedRows;
    }

    /**
     * New ingredient rows (on POST, or on PATCH without an existing row id)
     * must strictly reference an active catalog ingredient, an active unit and
     * a positive decimal quantity.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<int, Ingredient>  $ingredientsMap
     * @param  array<int, Unit>  $unitsMap
     * @return array<string, mixed>|null
     */
    private function validateNewIngredientRow(
        array $fields,
        string $key,
        array $ingredientsMap,
        array $unitsMap,
        DecimalParser $parser,
    ): ?array {
        $valid = true;

        // Disallow creating off-catalog descriptive entries via the cookbook form.
        if (array_key_exists('source_ingredient_name', $fields) && $fields['source_ingredient_name'] !== null) {
            $this->fail("{$key}.source_ingredient_name", "The {$key}.source_ingredient_name field is not allowed for new ingredients.");
            $valid = false;
        }

        if (array_key_exists('source_quantity_text', $fields) && $fields['source_quantity_text'] !== null) {
            $this->fail("{$key}.source_quantity_text", "The {$key}.source_quantity_text field is not allowed for new ingredients.");
            $valid = false;
        }

        $ingredientId = $fields['ingredient_id'] ?? null;

        if (! is_int($ingredientId) || ! isset($ingredientsMap[$ingredientId]) || ! $ingredientsMap[$ingredientId]->is_active) {
            $this->fail("{$key}.ingredient_id", "The selected {$key}.ingredient_id must be an active catalog ingredient.");
            $valid = false;
        }

        $unitId = $fields['unit_id'] ?? null;

        if (! is_int($unitId) || ! isset($unitsMap[$unitId]) || ! $unitsMap[$unitId]->is_active) {
            $this->fail("{$key}.unit_id", "The selected {$key}.unit_id must be an active unit.");
            $valid = false;
        }

        $quantity = $this->parsePositiveQuantity($fields['quantity'] ?? null, "{$key}.quantity", $parser);

        if ($quantity === null) {
            $valid = false;
        }

        $notes = $this->validateIngredientNotes($fields['notes'] ?? null, "{$key}.notes", $notesValid);

        if (! $notesValid) {
            $valid = false;
        }

        if (! $valid) {
            return null;
        }

        return [
            'ingredient_id' => $ingredientId,
            'unit_id' => $unitId,
            'quantity' => $quantity,
            'source_ingredient_name' => null,
            'source_quantity_text' => null,
            'notes' => $notes,
        ];
    }

    /**
     * Existing rows referenced by `id` during PATCH may preserve their own
     * previously saved inactive product/unit or off-catalog descriptive state,
     * but any replacement must use active catalog records.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<int, Ingredient>  $ingredientsMap
     * @param  array<int, Unit>  $unitsMap
     * @return array<string, mixed>|null
     */
    private function validateExistingIngredientRow(
        array $fields,
        string $key,
        RecipeIngredient $existing,
        array $ingredientsMap,
        array $unitsMap,
        DecimalParser $parser,
    ): ?array {
        $valid = true;

        $ingredientId = array_key_exists('ingredient_id', $fields) ? $fields['ingredient_id'] : $existing->ingredient_id;
        $preservingDescriptive = $existing->ingredient_id === null && $ingredientId === null;

        if ($preservingDescriptive) {
            $sourceName = array_key_exists('source_ingredient_name', $fields)
                ? $fields['source_ingredient_name']
                : $existing->source_ingredient_name;

            if (! is_string($sourceName) || $sourceName !== $existing->source_ingredient_name) {
                $this->fail("{$key}.source_ingredient_name", "The {$key}.source_ingredient_name field must preserve the existing descriptive ingredient name.");
                $valid = false;
            }

            $sourceQuantityText = array_key_exists('source_quantity_text', $fields)
                ? $fields['source_quantity_text']
                : $existing->source_quantity_text;

            if ($sourceQuantityText !== null && (! is_string($sourceQuantityText) || $sourceQuantityText !== $existing->source_quantity_text)) {
                $this->fail("{$key}.source_quantity_text", "The {$key}.source_quantity_text field cannot be changed arbitrarily.");
                $valid = false;
            }
        } else {
            if (! is_int($ingredientId) || ! isset($ingredientsMap[$ingredientId])) {
                $this->fail("{$key}.ingredient_id", "The selected {$key}.ingredient_id is invalid.");
                $valid = false;
            } elseif (! $ingredientsMap[$ingredientId]->is_active && $ingredientId !== $existing->ingredient_id) {
                $this->fail("{$key}.ingredient_id", "The selected {$key}.ingredient_id must be an active catalog ingredient.");
                $valid = false;
            }

            $sourceName = array_key_exists('source_ingredient_name', $fields)
                ? $fields['source_ingredient_name']
                : ($existing->ingredient_id !== null ? $existing->source_ingredient_name : null);

            if ($sourceName !== null && $sourceName !== $existing->source_ingredient_name) {
                $this->fail("{$key}.source_ingredient_name", "The {$key}.source_ingredient_name field cannot be set for catalog ingredients.");
                $valid = false;
            }

            $sourceQuantityText = array_key_exists('source_quantity_text', $fields)
                ? $fields['source_quantity_text']
                : ($existing->ingredient_id !== null ? $existing->source_quantity_text : null);

            if ($sourceQuantityText !== null && $sourceQuantityText !== $existing->source_quantity_text) {
                $this->fail("{$key}.source_quantity_text", "The {$key}.source_quantity_text field cannot be set for catalog ingredients.");
                $valid = false;
            }
        }

        // Unit: may stay NULL only if previously NULL on this row; otherwise active or unchanged.
        $unitId = array_key_exists('unit_id', $fields) ? $fields['unit_id'] : $existing->unit_id;

        if ($unitId === null) {
            if ($existing->unit_id !== null) {
                $this->fail("{$key}.unit_id", "The {$key}.unit_id field is required.");
                $valid = false;
            }
        } elseif (! is_int($unitId) || ! isset($unitsMap[$unitId])) {
            $this->fail("{$key}.unit_id", "The selected {$key}.unit_id is invalid.");
            $valid = false;
        } elseif (! $unitsMap[$unitId]->is_active && $unitId !== $existing->unit_id) {
            $this->fail("{$key}.unit_id", "The selected {$key}.unit_id must be an active unit.");
            $valid = false;
        }

        // Quantity: may stay NULL only if previously NULL on this row; otherwise positive decimal.
        $rawQuantity = array_key_exists('quantity', $fields) ? $fields['quantity'] : $existing->quantity;
        $quantity = null;

        if ($rawQuantity === null) {
            if ($existing->quantity !== null) {
                $this->fail("{$key}.quantity", "The {$key}.quantity field is required.");
                $valid = false;
            }
        } else {
            $quantity = $this->parsePositiveQuantity($rawQuantity, "{$key}.quantity", $parser);

            if ($quantity === null) {
                $valid = false;
            }
        }

        $notes = $this->validateIngredientNotes(
            array_key_exists('notes', $fields) ? $fields['notes'] : $existing->notes,
            "{$key}.notes",
            $notesValid,
        );

        if (! $notesValid) {
            $valid = false;
        }

        if (! $valid) {
            return null;
        }

        return [
            'ingredient_id' => $ingredientId,
            'unit_id' => $unitId,
            'quantity' => $quantity,
            'source_ingredient_name' => $sourceName,
            'source_quantity_text' => $sourceQuantityText,
            'notes' => $notes,
        ];
    }

    private function parsePositiveQuantity(mixed $value, string $key, DecimalParser $parser): ?string
    {
        if (! is_string($value)) {
            $this->fail($key, "The {$key} field must be a positive decimal number given as a string.");

            return null;
        }

        try {
            $parsed = $parser->parse($value, 14, 6);
        } catch (InvalidDecimalValue $e) {
            $this->fail($key, "The {$key} field is invalid: ".lcfirst($e->getMessage()));

            return null;
        }

        if (trim($parsed, '0.') === '') {
            $this->fail($key, "The {$key} field must be greater than zero.");

            return null;
        }

        return $parsed;
    }

    private function validateIngredientNotes(mixed $value, string $key, ?bool &$valid = null): ?string
    {
        $valid = true;

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            $this->fail($key, "The {$key} field must be a string or null.");
            $valid = false;

            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            $this->fail($key, "The {$key} field contains invalid control characters.");
            $valid = false;

            return null;
        }

        $trimmed = $this->trimUnicode($value);

        if (mb_strlen($trimmed) > self::MAX_INGREDIENT_NOTES_LENGTH) {
            $this->fail($key, "The {$key} field must not be greater than ".self::MAX_INGREDIENT_NOTES_LENGTH.' characters.');
            $valid = false;

            return null;
        }

        return $trimmed === '' ? null : $trimmed;
    }

    private function validateSteps(mixed $value): void
    {
        if (! is_array($value)) {
            $this->fail('steps', 'The steps field must be an array.');

            return;
        }

        if ($value === []) {
            $this->fail('steps', 'The steps field must contain at least one item.');

            return;
        }

        if (count($value) > self::MAX_STEPS) {
            $this->fail('steps', 'The steps field must not have more than '.self::MAX_STEPS.' items.');

            return;
        }

        $steps = [];

        foreach ($value as $index => $item) {
            $key = "steps.{$index}";

            if (! $item instanceof stdClass) {
                $this->fail($key, "The {$key} field must be an object.");

                continue;
            }

            $fields = get_object_vars($item);
            $this->rejectUnknown($fields, ['instruction'], "{$key}.");

            $instruction = $fields['instruction'] ?? null;

            if (! is_string($instruction)) {
                $this->fail("{$key}.instruction", "The {$key}.instruction field must be a string.");

                continue;
            }

            if ($this->hasDisallowedMultilineControlChars($instruction)) {
                $this->fail("{$key}.instruction", "The {$key}.instruction field contains invalid control characters.");

                continue;
            }

            $trimmed = $this->trimUnicode($instruction);

            if ($trimmed === '') {
                $this->fail("{$key}.instruction", "The {$key}.instruction field must not be empty.");

                continue;
            }

            if (mb_strlen($trimmed) > self::MAX_STEP_INSTRUCTION_LENGTH) {
                $this->fail(
                    "{$key}.instruction",
                    "The {$key}.instruction field must not be greater than ".self::MAX_STEP_INSTRUCTION_LENGTH.' characters.',
                );

                continue;
            }

            $steps[] = ['instruction' => $trimmed];
        }

        $this->payload['steps'] = $steps;
    }

    /**
     * @param  array<array-key, mixed>  $fields
     * @param  list<string>  $allowed
     */
    private function rejectUnknown(array $fields, array $allowed, string $prefix): void
    {
        foreach (array_keys($fields) as $field) {
            if (! in_array((string) $field, $allowed, true)) {
                $this->fail($prefix.$field, "The {$prefix}{$field} field is not allowed.");
            }
        }
    }

    private function fail(string $key, string $message): void
    {
        $this->errors->errors()->add($key, $message);
    }

    private function hasDisallowedMultilineControlChars(string $value): bool
    {
        return preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1;
    }

    private function trimUnicode(string $value): string
    {
        return preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $value) ?? '';
    }
}
