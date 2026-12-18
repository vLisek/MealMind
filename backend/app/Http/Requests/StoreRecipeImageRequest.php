<?php

namespace App\Http\Requests;

use App\Services\Recipes\RecipeImageInspector;
use App\Services\Recipes\ValidatedRecipeImage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class StoreRecipeImageRequest extends FormRequest
{
    private ?ValidatedRecipeImage $validatedImage = null;

    public function authorize(): bool
    {
        Gate::authorize('manageImage', $this->route('recipe'));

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
            $this->validatedImage = null;

            foreach (array_keys($this->all()) as $field) {
                if ($field !== 'image') {
                    $name = mb_scrub((string) $field);
                    $validator->errors()->add($name, "The {$name} field is not allowed.");
                }
            }

            $file = $this->file('image');

            if (! $file instanceof UploadedFile) {
                $validator->errors()->add('image', 'The image field is required and must be a file.');

                return;
            }

            $result = app(RecipeImageInspector::class)->inspect($file);

            if ($result['error'] !== null || $result['image'] === null) {
                $validator->errors()->add('image', $result['error'] ?? 'The uploaded image is invalid.');

                return;
            }

            $this->validatedImage = $result['image'];
        });
    }

    public function imageFile(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('image');

        return $file;
    }

    public function imageMeta(): ValidatedRecipeImage
    {
        /** @var ValidatedRecipeImage $meta */
        $meta = $this->validatedImage;

        return $meta;
    }
}
