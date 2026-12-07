<?php

namespace App\Services\Auth;

use App\Exceptions\Auth\InvalidResetToken;
use App\Models\User;
use App\Models\UserTwoFactor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

class ResetPasswordService
{
    public function __construct(
        private readonly PasswordService $passwordService,
        private readonly CredentialInvalidationService $credentialInvalidationService
    ) {}

    public function reset(
        string $email,
        #[\SensitiveParameter] string $token,
        #[\SensitiveParameter] string $password
    ): void {
        $email = User::normalizeEmail($email);

        $successful = (new Timebox)->call(function () use (
            $email,
            $token,
            $password
        ) {
            return DB::transaction(function () use (
                $email,
                $token,
                $password
            ) {
                $user = User::query()
                    ->where('email', $email)
                    ->lockForUpdate()
                    ->first();

                if ($user === null) {
                    return false;
                }

                $status = Password::broker('users')->reset(
                    [
                        'email' => $email,
                        'token' => $token,
                        'password' => $password,
                    ],
                    function (
                        User $user,
                        #[\SensitiveParameter] string $password
                    ): void {
                        $user->forceFill([
                            'password' => $this->passwordService
                                ->hash($password),
                            'remember_token' => Str::random(60),
                        ])->save();

                        // #26: drop an unconfirmed TOTP setup. A confirmed
                        // second factor and its recovery codes stay; pending
                        // login challenges are invalidated by the
                        // auth_version change below.
                        UserTwoFactor::query()
                            ->whereKey($user->id)
                            ->whereNull('confirmed_at')
                            ->delete();

                        $this->credentialInvalidationService
                            ->invalidateAll(
                                $user->id,
                                'password_reset'
                            );
                    }
                );

                return $status === Password::PASSWORD_RESET;
            });
        }, (int) config('auth.timebox_duration', 200000));

        if (! $successful) {
            throw new InvalidResetToken;
        }
    }
}
