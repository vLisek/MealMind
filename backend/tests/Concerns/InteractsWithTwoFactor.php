<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Models\UserTwoFactor;
use App\Services\Auth\RecoveryCodeService;
use App\Services\Auth\TotpService;
use Illuminate\Support\Facades\DB;

/**
 * Helpers for TOTP tests (#26).
 */
trait InteractsWithTwoFactor
{
    /**
     * Freeze time in the middle of a 30-second step, so step boundaries
     * never make a test flaky.
     */
    protected function freezeTotpTime(string $at = '2026-12-07 10:00:15'): void
    {
        $this->travelTo(now('UTC')->parse($at.' UTC'));
    }

    /**
     * Create a confirmed TOTP configuration directly in the database.
     *
     * @return array{secret: string, recovery_codes: list<string>}
     */
    protected function enableTwoFactor(User $user, ?int $lastUsedStep = null): array
    {
        $secret = app(TotpService::class)->generateSecret();

        $codes = DB::transaction(function () use ($user, $secret, $lastUsedStep) {
            $twoFactor = new UserTwoFactor;
            $twoFactor->forceFill([
                'user_id' => $user->id,
                'secret' => $secret,
                'setup_expires_at' => null,
                'confirmed_at' => now('UTC')->startOfSecond(),
                'last_used_step' => $lastUsedStep,
            ])->save();

            return app(RecoveryCodeService::class)->replace($user);
        });

        return ['secret' => $secret, 'recovery_codes' => $codes];
    }

    protected function totpCode(string $secret, int $stepOffset = 0): string
    {
        $totp = app(TotpService::class);

        return $totp->codeForStep($secret, $totp->currentStep() + $stepOffset);
    }

    protected function lastUsedStep(User $user): ?int
    {
        $value = DB::table('user_two_factors')
            ->where('user_id', $user->id)
            ->value('last_used_step');

        return $value === null ? null : (int) $value;
    }
}
