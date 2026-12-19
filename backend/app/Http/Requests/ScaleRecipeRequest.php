<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Query parameters of `GET /api/recipes/{recipe}/scaled?servings={N}`.
 */
class ScaleRecipeRequest extends FormRequest
{
    public const MIN_SERVINGS = 1;

    public const MAX_SERVINGS = 100;

    public function authorize(): bool
    {
        Gate::authorize('view', $this->route('recipe'));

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
            'servings' => ['required', 'integer', 'min:'.self::MIN_SERVINGS, 'max:'.self::MAX_SERVINGS],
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
        });
    }

    public function targetServings(): int
    {
        return (int) $this->validated('servings');
    }
}
