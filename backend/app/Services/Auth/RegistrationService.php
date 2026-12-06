<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrationService
{
    public function __construct(
        private readonly PasswordService $passwordService,
    ) {}

    public function register(
        string $name,
        string $email,
        #[\SensitiveParameter] string $password
    ): User {
        $normalizedEmail = User::normalizeEmail($email);

        $passwordHash = $this->passwordService->hash(
            $password
        );

        return DB::transaction(function () use (
            $name,
            $normalizedEmail,
            $passwordHash
        ) {
            try {
                $user = User::create([
                    'name' => $name,
                    'email' => $normalizedEmail,
                    'password' => $passwordHash,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'email' => [
                        'The provided email address cannot be used.',
                    ],
                ]);
            }

            $user->profile()->create([]);

            return $user;
        });
    }
}
