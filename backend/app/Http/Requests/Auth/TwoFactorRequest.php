<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base request for the TOTP endpoints (#26): input is read only from the
 * JSON body, never from the query string.
 */
abstract class TwoFactorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        return $this->json()->all();
    }

    /**
     * @return list<string>
     */
    protected function currentPasswordRules(): array
    {
        return [
            'bail',
            'required',
            'string',
            'max:'.config('security.password.max_length'),
        ];
    }

    /**
     * @return list<string>
     */
    protected function totpCodeRules(): array
    {
        return ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/'];
    }

    /**
     * Exactly one of `code` (6-digit TOTP) or `recovery_code`.
     *
     * @return array<string, list<string>>
     */
    protected function secondFactorRules(): array
    {
        return [
            'code' => [
                'bail',
                'required_without:recovery_code',
                'prohibits:recovery_code',
                'string',
                'regex:/\A[0-9]{6}\z/',
            ],
            'recovery_code' => [
                'bail',
                'required_without:code',
                'string',
                'max:64',
            ],
        ];
    }
}
