<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->json('email');

        if (is_string($email)) {
            $this->merge([
                'email' => User::normalizeEmail($email),
            ]);
        }
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    public function rules(): array
    {
        return [
            'email' => [
                'bail',
                'required',
                'string',
                'max:255',
                'regex:/\A[\x21-\x7E]+\z/',
                'email:rfc',
            ],
            'password' => [
                'bail',
                'required',
                'string',
                'max:'.config('security.password.max_length'),
            ],
        ];
    }
}
