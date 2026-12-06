<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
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
            'name' => [
                'bail',
                'required',
                'string',
                'max:255',
                'not_regex:/[\x00-\x1F\x7F]/',
            ],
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
            'role' => ['missing'],
            'auth_version' => ['missing'],
            'email_verified_at' => ['missing'],
            'remember_token' => ['missing'],
        ];
    }
}
