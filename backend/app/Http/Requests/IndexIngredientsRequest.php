<?php

namespace App\Http\Requests;

use App\Enums\NutritionStatus;
use App\Models\Ingredient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Query parameters of `GET /api/ingredients`. Unknown parameters are rejected.
 */
class IndexIngredientsRequest extends FormRequest
{
    public const SORTS = ['name', 'created_at', 'updated_at'];

    public const DIRECTIONS = ['asc', 'desc'];

    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public const MAX_PAGE = 1_000_000;

    public const MAX_QUERY_LENGTH = 100;

    /** Checked here, so a forbidden request gets 403 before any validation. */
    public function authorize(): bool
    {
        Gate::authorize('viewAny', Ingredient::class);

        return true;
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
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'sort' => ['nullable', 'string', Rule::in(self::SORTS)],
            'direction' => ['nullable', 'string', Rule::in(self::DIRECTIONS)],
            'nutrition_status' => ['nullable', 'string', Rule::in(NutritionStatus::values())],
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

    /**
     * @return array<string, mixed> validated parameters that were actually given
     */
    public function filters(): array
    {
        return array_filter($this->validated(), fn (mixed $value): bool => $value !== null);
    }
}
