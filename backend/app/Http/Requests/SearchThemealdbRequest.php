<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Query of `GET /api/themealdb/meals` (#52).
 */
class SearchThemealdbRequest extends FormRequest
{
    public const MIN_QUERY_LENGTH = 2;

    public const MAX_QUERY_LENGTH = 100;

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
            'q' => ['bail', 'required', 'string', 'min:'.self::MIN_QUERY_LENGTH, 'max:'.self::MAX_QUERY_LENGTH],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_keys($this->query()) as $parameter) {
                if ($parameter !== 'q') {
                    $name = mb_scrub((string) $parameter);
                    $validator->errors()->add($name, "The {$name} parameter is not allowed.");
                }
            }

            $query = $this->query('q');

            if (is_string($query) && preg_match('/\A[^\p{Cc}]*\z/u', $query) !== 1) {
                $validator->errors()->add('q', 'The q field must be valid text without control characters.');
            }
        });
    }
}
