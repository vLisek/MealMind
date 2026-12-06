<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CredentialInvalidationService
{
    public function invalidateAll(
        int $userId,
        string $reason
    ): void {
        if (! in_array($reason, [
            'password_reset',
            'two_factor_enabled',
            'two_factor_disabled',
        ], true)) {
            throw new InvalidArgumentException(
                'Unsupported credential invalidation reason.'
            );
        }

        DB::transaction(function () use ($userId, $reason) {
            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            $now = now('UTC')->toImmutable()->startOfSecond();

            $user->forceFill([
                'auth_version' => $user->auth_version + 1,
            ])->save();

            $user->authSessions()
                ->whereNull('revoked_at')
                ->update([
                    'revoked_at' => $now,
                    'revocation_reason' => $reason,
                ]);
        });
    }
}
