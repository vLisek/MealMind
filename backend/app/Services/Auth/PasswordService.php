<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PasswordService
{
    public function hash(
        #[\SensitiveParameter] string $password
    ): string {
        return Hash::driver('argon2id')->make($password);
    }

    public function verify(
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $storedHash
    ): bool {
        if ($password === '' || $storedHash === '') {
            return false;
        }

        $algorithm = password_get_info($storedHash)['algoName'];

        return match ($algorithm) {
            'argon2id' => Hash::driver('argon2id')->check(
                $password,
                $storedHash
            ),
            'bcrypt' => $this->verifyBcrypt(
                $password,
                $storedHash
            ),
            default => false,
        };
    }

    public function needsRehash(
        #[\SensitiveParameter] string $storedHash
    ): bool {
        return Hash::driver('argon2id')->needsRehash(
            $storedHash
        );
    }

    /**
     * Verify credentials and upgrade the password hash when necessary.
     *
     * Return a verified user snapshot, or null if credentials are
     * invalid or have changed during authentication.
     */
    public function verifyForLogin(
        #[\SensitiveParameter] User $candidate,
        #[\SensitiveParameter] string $password
    ): ?User {
        $storedHash = $candidate->getAuthPassword();
        $authVersion = $candidate->auth_version;

        if (! $this->verify($password, $storedHash)) {
            return null;
        }

        $replacementHash = $this->needsRehash($storedHash)
            ? $this->hash($password)
            : null;

        return DB::transaction(function () use (
            $candidate,
            $storedHash,
            $authVersion,
            $replacementHash
        ) {
            $user = User::query()
                ->whereKey($candidate->getKey())
                ->lockForUpdate()
                ->first();

            if (
                $user === null
                || $user->auth_version !== $authVersion
                || ! hash_equals(
                    $user->getAuthPassword(),
                    $storedHash
                )
            ) {
                return null;
            }

            if ($replacementHash !== null) {
                $user->forceFill([
                    'password' => $replacementHash,
                ])->save();
            }

            return $user;
        });
    }

    private function verifyBcrypt(
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $storedHash
    ): bool {
        if (
            strlen($password) > 72
            || str_contains($password, "\0")
        ) {
            return false;
        }

        return Hash::driver('bcrypt')->check(
            $password,
            $storedHash
        );
    }
}
