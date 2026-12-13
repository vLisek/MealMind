<?php

namespace App\Http\Requests;

use App\Enums\DietType;
use App\Enums\NutritionGoal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class UpdateProfileRequest extends FormRequest
{
    /** @var list<string> */
    public const ALLOWED_FIELDS = [
        'name',
        'diet_type',
        'allergies',
        'intolerances',
        'food_preferences',
        'food_restrictions',
        'nutrition_goal',
        'daily_calorie_target',
        'protein_target_g',
        'carbohydrate_target_g',
        'fat_target_g',
    ];

    /** @var list<string> */
    private const COLLECTION_FIELDS = [
        'allergies',
        'intolerances',
        'food_preferences',
        'food_restrictions',
    ];

    /** @var list<string> */
    private const MACRO_FIELDS = [
        'protein_target_g',
        'carbohydrate_target_g',
        'fat_target_g',
    ];

    private const MAX_COLLECTION_ITEMS = 50;

    private const MAX_COLLECTION_ITEM_LENGTH = 64;

    private const MIN_CALORIE_TARGET = 1;

    private const MAX_CALORIE_TARGET = 10000;

    private const MAX_MACRO_TARGET = 1000;

    /** @var array<string, mixed> */
    private array $normalizedPatch = [];

    public function authorize(): bool
    {
        return true;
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
            $this->validateRawJsonPayload($validator);
        });
    }

    /**
     * Returns only the fields explicitly present in the validated PATCH payload,
     * preserving intentional `null`, `0`, and `[]` values.
     *
     * @return array<string, mixed>
     */
    public function validatedPatchData(): array
    {
        return $this->normalizedPatch;
    }

    private function validateRawJsonPayload(Validator $validator): void
    {
        $this->normalizedPatch = [];

        if (! $this->isJson()) {
            if (trim($this->getContent()) !== '') {
                $validator->errors()->add('body', 'The request body must be a JSON object.');
            }

            return;
        }

        $rawContent = $this->getContent();
        if (trim($rawContent) === '') {
            return;
        }

        $decoded = json_decode($rawContent, false);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new BadRequestHttpException('The request body contains invalid JSON.');
        }

        if ($decoded instanceof \stdClass) {
            $rawFields = get_object_vars($decoded);
        } elseif ($decoded === []) {
            // Laravel's test helper `patchJson($uri, [])` serializes an empty PHP array as `[]`.
            $rawFields = [];
        } else {
            $validator->errors()->add('body', 'The request body must be a JSON object.');

            return;
        }

        foreach ($rawFields as $field => $value) {
            if (! in_array($field, self::ALLOWED_FIELDS, true)) {
                $validator->errors()->add($field, "The {$field} field is not allowed.");
            }
        }

        if (array_key_exists('name', $rawFields)) {
            $this->validateName($validator, $rawFields['name']);
        }

        if (array_key_exists('diet_type', $rawFields)) {
            $this->validateEnumField($validator, 'diet_type', $rawFields['diet_type'], DietType::values());
        }

        if (array_key_exists('nutrition_goal', $rawFields)) {
            $this->validateEnumField($validator, 'nutrition_goal', $rawFields['nutrition_goal'], NutritionGoal::values());
        }

        foreach (self::COLLECTION_FIELDS as $field) {
            if (array_key_exists($field, $rawFields)) {
                $this->validateCollectionField($validator, $field, $rawFields[$field]);
            }
        }

        if (array_key_exists('daily_calorie_target', $rawFields)) {
            $this->validateDailyCalorieTarget($validator, $rawFields['daily_calorie_target']);
        }

        foreach (self::MACRO_FIELDS as $field) {
            if (array_key_exists($field, $rawFields)) {
                $this->validateMacroTarget($validator, $field, $rawFields[$field]);
            }
        }
    }

    private function validateName(Validator $validator, mixed $value): void
    {
        if (! is_string($value)) {
            $validator->errors()->add('name', 'The name field must be a string.');

            return;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            $validator->errors()->add('name', 'The name field contains invalid control characters.');

            return;
        }

        $trimmed = $this->trimUnicode($value);

        if ($trimmed === '') {
            $validator->errors()->add('name', 'The name field must not be empty.');

            return;
        }

        if (mb_strlen($value, 'UTF-8') > 255 || mb_strlen($trimmed, 'UTF-8') > 255) {
            $validator->errors()->add('name', 'The name field must not be greater than 255 characters.');

            return;
        }

        $this->normalizedPatch['name'] = $trimmed;
    }

    /**
     * @param  list<string>  $allowedValues
     */
    private function validateEnumField(Validator $validator, string $field, mixed $value, array $allowedValues): void
    {
        if ($value === null) {
            $this->normalizedPatch[$field] = null;

            return;
        }

        if (! is_string($value) || ! in_array($value, $allowedValues, true)) {
            $validator->errors()->add($field, "The selected {$field} is invalid.");

            return;
        }

        $this->normalizedPatch[$field] = $value;
    }

    private function validateCollectionField(Validator $validator, string $field, mixed $value): void
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $validator->errors()->add($field, "The {$field} field must be an array.");

            return;
        }

        if (count($value) > self::MAX_COLLECTION_ITEMS) {
            $validator->errors()->add(
                $field,
                "The {$field} field must not have more than ".self::MAX_COLLECTION_ITEMS.' items.',
            );

            return;
        }

        $normalizedItems = [];
        $seen = [];
        $hasError = false;

        foreach ($value as $index => $item) {
            if (! is_string($item)) {
                $validator->errors()->add("{$field}.{$index}", "Each item in {$field} must be a string.");
                $hasError = true;

                continue;
            }

            if (preg_match('/[\x00-\x1F\x7F]/', $item) === 1) {
                $validator->errors()->add(
                    "{$field}.{$index}",
                    "Items in {$field} must not contain control characters.",
                );
                $hasError = true;

                continue;
            }

            $trimmed = $this->trimUnicode($item);

            if ($trimmed === '') {
                $validator->errors()->add("{$field}.{$index}", "Items in {$field} must not be empty.");
                $hasError = true;

                continue;
            }

            if (mb_strlen($trimmed, 'UTF-8') > self::MAX_COLLECTION_ITEM_LENGTH) {
                $validator->errors()->add(
                    "{$field}.{$index}",
                    "Items in {$field} must not be greater than ".self::MAX_COLLECTION_ITEM_LENGTH.' characters.',
                );
                $hasError = true;

                continue;
            }

            $normalized = mb_strtolower($trimmed, 'UTF-8');

            if (! isset($seen[$normalized])) {
                $seen[$normalized] = true;
                $normalizedItems[] = $normalized;
            }
        }

        if (! $hasError) {
            $this->normalizedPatch[$field] = $normalizedItems;
        }
    }

    private function validateDailyCalorieTarget(Validator $validator, mixed $value): void
    {
        if ($value === null) {
            $this->normalizedPatch['daily_calorie_target'] = null;

            return;
        }

        if (! is_int($value)) {
            $validator->errors()->add('daily_calorie_target', 'The daily_calorie_target field must be an integer.');

            return;
        }

        if ($value < self::MIN_CALORIE_TARGET || $value > self::MAX_CALORIE_TARGET) {
            $validator->errors()->add(
                'daily_calorie_target',
                'The daily_calorie_target field must be between '.self::MIN_CALORIE_TARGET.' and '.self::MAX_CALORIE_TARGET.'.',
            );

            return;
        }

        $this->normalizedPatch['daily_calorie_target'] = $value;
    }

    private function validateMacroTarget(Validator $validator, string $field, mixed $value): void
    {
        if ($value === null) {
            $this->normalizedPatch[$field] = null;

            return;
        }

        if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value)) {
            $validator->errors()->add($field, "The {$field} field must be a number.");

            return;
        }

        if ($value < 0 || $value > self::MAX_MACRO_TARGET) {
            $validator->errors()->add(
                $field,
                "The {$field} field must be between 0 and ".self::MAX_MACRO_TARGET.'.',
            );

            return;
        }

        if (is_float($value)) {
            $formatted = rtrim(rtrim(sprintf('%.10F', $value), '0'), '.');
            if (preg_match('/^\d+(?:\.\d{1,2})?$/', $formatted) !== 1) {
                $validator->errors()->add(
                    $field,
                    "The {$field} field must not have more than 2 decimal places.",
                );

                return;
            }
        }

        $this->normalizedPatch[$field] = round((float) $value, 2);
    }

    private function trimUnicode(string $value): string
    {
        return preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', $value) ?? trim($value);
    }
}
