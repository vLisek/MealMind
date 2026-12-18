<?php

namespace App\Http\Requests;

use App\Enums\RecipeVisibility;
use App\Models\Recipe;
use App\Services\Recipes\RecipeSearch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Query parameters of `GET /api/recipes` (authenticated user's cookbook).
 * Unknown parameters are rejected with 422.
 */
class IndexRecipesRequest extends FormRequest
{
    public const MAX_PER_PAGE = 50;

    public const MAX_PAGE = 1_000_000;

    public const MAX_QUERY_LENGTH = 100;

    public const MAX_TAG_LENGTH = 100;

    public const MAX_PREPARATION_TIME = 10_080;

    public function authorize(): bool
    {
        Gate::authorize('viewAny', Recipe::class);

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
            'category_id' => ['nullable', 'integer', 'min:1'],
            'tag' => ['nullable', 'string', 'max:'.self::MAX_TAG_LENGTH],
            'visibility' => ['nullable', 'string', Rule::in(RecipeVisibility::values())],
            'max_preparation_time' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_PREPARATION_TIME],
            'sort' => ['nullable', 'string', Rule::in(RecipeSearch::SORTS)],
            'direction' => ['nullable', 'string', Rule::in(RecipeSearch::DIRECTIONS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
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

            foreach (['q', 'tag'] as $textParam) {
                $value = $this->query($textParam);

                if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
                    $validator->errors()->add($textParam, "The {$textParam} field must be valid UTF-8.");
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return array_filter($this->validated(), static fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
