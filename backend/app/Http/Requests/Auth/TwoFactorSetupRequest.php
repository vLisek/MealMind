<?php

namespace App\Http\Requests\Auth;

class TwoFactorSetupRequest extends TwoFactorRequest
{
    public function rules(): array
    {
        return [
            'current_password' => $this->currentPasswordRules(),
        ];
    }
}
