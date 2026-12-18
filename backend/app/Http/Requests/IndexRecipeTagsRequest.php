<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class IndexRecipeTagsRequest extends FormRequest
{
    public const DEFAULT_LIMIT = 30;

    public const MAX_LIMIT = 50;

    public const MAX_QUERY_LENGTH = 50;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return $this->query();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:'.self::MAX_QUERY_LENGTH],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_keys($this->query()) as $parameter) {
                if (! array_key_exists($parameter, $this->rules())) {
                    $name = mb_scrub((string) $parameter);
                    $validator->errors()->add($name, "The {$name} parameter is not allowed.");
                }
            }

            $query = $this->query('q');

            if (is_string($query) && ! mb_check_encoding($query, 'UTF-8')) {
                $validator->errors()->add('q', 'The q field must be valid UTF-8.');
            }
        });
    }
}
