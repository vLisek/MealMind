<?php

namespace App\Http\Requests\Auth;

class TwoFactorConfirmRequest extends TwoFactorRequest
{
    public function rules(): array
    {
        return [
            'code' => $this->totpCodeRules(),
        ];
    }
}
