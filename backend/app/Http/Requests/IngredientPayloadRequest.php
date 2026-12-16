<?php

namespace App\Http\Requests;

use App\Enums\NutrientField;
use App\Exceptions\Ingredients\InvalidDecimalValue;
use App\Services\Ingredients\DecimalParser;
use App\Services\Ingredients\IngredientNameNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use stdClass;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * JSON body of creating and patching a catalog product. The raw body is
 * validated, so that an omitted field, `null` and `""` stay different things
 * (the global middleware would turn `""` into `null`). Only listed fields are
 * accepted; IDs, normalized names and provenance cannot be set by a client.
 */
abstract class IngredientPayloadRequest extends FormRequest
{
    public const MAX_NAME_LENGTH = 255;

    public const MAX_DESCRIPTION_LENGTH = 2000;

    public const MAX_ALIASES = 30;

    public const LOCALES = ['pl', 'en'];

    private const FIELDS = ['name', 'description', 'density_g_per_ml', 'is_active', 'aliases', 'nutrition'];

    /** @var array<string, mixed> */
    private array $payload = [];

    private Validator $errors;

    abstract protected function requiresName(): bool;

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
     * Validated values of the fields that were present in the request.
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

        // `[]` is how an empty PHP array is serialized by the test helpers.
        if ($body === []) {
            $body = new stdClass;
        }

        if (! $body instanceof stdClass) {
            $this->fail('body', 'The request body must be a JSON object.');

            return;
        }

        $fields = get_object_vars($body);
        $this->rejectUnknown($fields, self::FIELDS, '');

        if ($this->requiresName() && ! array_key_exists('name', $fields)) {
            $this->fail('name', 'The name field is required.');
        }

        if (array_key_exists('name', $fields)) {
            $name = $this->name($fields['name'], 'name');

            if ($name !== null) {
                $this->payload['name'] = $name['name'];
                $this->payload['normalized_name'] = $name['normalized_name'];
            }
        }

        if (array_key_exists('description', $fields)) {
            $this->description($fields['description']);
        }

        if (array_key_exists('density_g_per_ml', $fields)) {
            $this->density($fields['density_g_per_ml']);
        }

        if (array_key_exists('is_active', $fields)) {
            if (is_bool($fields['is_active'])) {
                $this->payload['is_active'] = $fields['is_active'];
            } else {
                $this->fail('is_active', 'The is_active field must be true or false.');
            }
        }

        if (array_key_exists('aliases', $fields)) {
            $this->aliases($fields['aliases']);
        }

        if (array_key_exists('nutrition', $fields)) {
            $this->nutrition($fields['nutrition']);
        }
    }

    /**
     * @return array{name: string, normalized_name: string}|null
     */
    private function name(mixed $value, string $key): ?array
    {
        if (! is_string($value)) {
            $this->fail($key, "The {$key} field must be a string.");

            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            $this->fail($key, "The {$key} field contains invalid control characters.");

            return null;
        }

        $name = $this->trimUnicode($value);
        $normalized = (new IngredientNameNormalizer)->normalize($name);

        if ($normalized === '') {
            $this->fail($key, "The {$key} field must not be empty.");

            return null;
        }

        if (mb_strlen($name) > self::MAX_NAME_LENGTH || mb_strlen($normalized) > self::MAX_NAME_LENGTH) {
            $this->fail($key, "The {$key} field must not be greater than ".self::MAX_NAME_LENGTH.' characters.');

            return null;
        }

        return ['name' => $name, 'normalized_name' => $normalized];
    }

    private function description(mixed $value): void
    {
        if ($value !== null && ! is_string($value)) {
            $this->fail('description', 'The description field must be a string or null.');

            return;
        }

        // Line breaks and tabs are kept; PostgreSQL cannot store NUL at all.
        if ($value !== null && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1) {
            $this->fail('description', 'The description field contains invalid control characters.');

            return;
        }

        $description = $value === null ? '' : $this->trimUnicode($value);

        if (mb_strlen($description) > self::MAX_DESCRIPTION_LENGTH) {
            $this->fail(
                'description',
                'The description field must not be greater than '.self::MAX_DESCRIPTION_LENGTH.' characters.',
            );

            return;
        }

        $this->payload['description'] = $description === '' ? null : $description;
    }

    private function density(mixed $value): void
    {
        $key = 'density_g_per_ml';

        if ($value === null) {
            $this->payload[$key] = null;

            return;
        }

        $parsed = $this->decimal($value, $key, fn (string $raw): string => (new DecimalParser)->parse($raw, 12, 6));

        if ($parsed === null) {
            return;
        }

        if (trim($parsed, '0.') === '') {
            $this->fail($key, "The {$key} field must be greater than zero.");

            return;
        }

        $this->payload[$key] = $parsed;
    }

    private function aliases(mixed $value): void
    {
        if (! is_array($value)) {
            $this->fail('aliases', 'The aliases field must be an array.');

            return;
        }

        if (count($value) > self::MAX_ALIASES) {
            $this->fail('aliases', 'The aliases field must not have more than '.self::MAX_ALIASES.' items.');

            return;
        }

        $aliases = [];
        $seen = [];

        foreach ($value as $index => $item) {
            $key = "aliases.{$index}";

            if (! $item instanceof stdClass) {
                $this->fail($key, "The {$key} field must be an object.");

                continue;
            }

            $fields = get_object_vars($item);
            $this->rejectUnknown($fields, ['name', 'locale'], "{$key}.");
            $locale = $fields['locale'] ?? null;

            if ($locale !== null && ! in_array($locale, self::LOCALES, true)) {
                $this->fail("{$key}.locale", "The selected {$key}.locale is invalid.");
            }

            $name = $this->name($fields['name'] ?? null, "{$key}.name");

            if ($name === null) {
                continue;
            }

            if (isset($seen[$name['normalized_name']])) {
                $this->fail("{$key}.name", "The {$key}.name field duplicates another alias.");

                continue;
            }

            $seen[$name['normalized_name']] = true;
            $aliases[] = $name + ['locale' => is_string($locale) ? $locale : null];
        }

        $this->payload['aliases'] = $aliases;
    }

    private function nutrition(mixed $value): void
    {
        if ($value === null) {
            $this->payload['nutrition'] = null;

            return;
        }

        if (! $value instanceof stdClass) {
            $this->fail('nutrition', 'The nutrition field must be an object or null.');

            return;
        }

        $fields = get_object_vars($value);
        $this->rejectUnknown($fields, NutrientField::values(), 'nutrition.');
        $values = [];

        foreach (NutrientField::cases() as $field) {
            if (! array_key_exists($field->value, $fields)) {
                continue;
            }

            $raw = $fields[$field->value];
            $values[$field->value] = $raw === null
                ? null
                : $this->decimal($raw, "nutrition.{$field->value}", $field->parse(...));
        }

        $this->payload['nutrition'] = $values;
    }

    /**
     * @param  callable(string): string  $parse
     */
    private function decimal(mixed $value, string $key, callable $parse): ?string
    {
        if (! is_string($value)) {
            $this->fail($key, "The {$key} field must be a decimal number given as a string, or null.");

            return null;
        }

        try {
            return $parse($value);
        } catch (InvalidDecimalValue $e) {
            $this->fail($key, "The {$key} field is invalid: ".lcfirst($e->getMessage()));

            return null;
        }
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

    private function trimUnicode(string $value): string
    {
        return preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $value);
    }
}
