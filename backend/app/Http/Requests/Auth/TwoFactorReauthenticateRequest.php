<?php

namespace App\Http\Requests\Auth;

/**
 * DELETE /api/auth/2fa and POST /api/auth/2fa/recovery-codes: current
 * password plus exactly one second factor.
 */
class TwoFactorReauthenticateRequest extends TwoFactorRequest
{
    public function rules(): array
    {
        return [
            'current_password' => $this->currentPasswordRules(),
            ...$this->secondFactorRules(),
        ];
    }
}
