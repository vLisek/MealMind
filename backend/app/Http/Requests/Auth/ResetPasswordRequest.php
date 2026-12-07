<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->isJson()) {
            return;
        }

        $email = $this->json('email');

        if (is_string($email)) {
            $this->merge([
                'email' => User::normalizeEmail($email),
            ]);
        }
    }

    public function validationData(): array
    {
        return $this->isJson()
            ? $this->json()->all()
            : [];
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
            'token' => [
                'bail',
                'required',
                'string',
                'size:64',
                'regex:/\A[a-f0-9]{64}\z/',
            ],
            'password' => [
                'bail',
                'required',
                'string',
                'min:'.config('security.password.min_length'),
                'max:'.config('security.password.max_length'),
                'not_regex:/\A[\p{Z}\x{0009}-\x{000D}\x{0085}]+\z/u',
                'confirmed',
            ],
            'password_confirmation' => [
                'required',
                'string',
                'max:'.config('security.password.max_length'),
            ],
        ];
    }
}
