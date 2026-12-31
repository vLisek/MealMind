<?php

namespace App\Http\Requests;

use App\Models\Recipe;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Body of `POST /api/recipe-imports` (#52). Only the source id is accepted:
 * never a URL, an owner or recipe content.
 */
class StoreRecipeImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('create', Recipe::class);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return $this->isJson() ? $this->json()->all() : [];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'external_id' => ['bail', 'required', 'string', 'regex:/\A[1-9][0-9]{0,19}\z/'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_keys($this->validationData()) as $field) {
                if ((string) $field !== 'external_id') {
                    $name = mb_scrub((string) $field);
                    $validator->errors()->add($name, "The {$name} field is not allowed.");
                }
            }
        });
    }
}
