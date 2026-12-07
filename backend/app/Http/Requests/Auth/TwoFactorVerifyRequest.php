<?php

namespace App\Http\Requests\Auth;

class TwoFactorVerifyRequest extends TwoFactorRequest
{
    public function rules(): array
    {
        return [
            'challenge_token' => ['bail', 'required', 'string', 'max:255'],
            ...$this->secondFactorRules(),
        ];
    }
}
