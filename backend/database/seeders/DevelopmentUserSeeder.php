<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Seeder deweloperski: tworzy lokalnego administratora i zwykłego użytkownika.
 *
 * - Uruchamiany WYŁĄCZNIE jawnie: php artisan db:seed --class=DevelopmentUserSeeder
 *   (nie jest wywoływany z DatabaseSeeder).
 * - Działa tylko w środowisku `local`.
 * - Hasło pochodzi ze zmiennej środowiskowej DEV_SEED_PASSWORD (nigdy z repozytorium
 *   i nigdy nie jest wypisywane ani logowane).
 * - Istniejących kont NIE modyfikuje — w szczególności nie nadaje im roli admin.
 */
class DevelopmentUserSeeder extends Seeder
{
    public const ADMIN_EMAIL = 'admin@mealmind.local';

    public const USER_EMAIL = 'user@mealmind.local';

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException(
                'DevelopmentUserSeeder may only run in the "local" environment.'
            );
        }

        $password = env('DEV_SEED_PASSWORD');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException(
                'Set DEV_SEED_PASSWORD in your local environment to run DevelopmentUserSeeder.'
            );
        }

        $hash = Hash::make($password);

        $this->seedUser('Dev Admin', self::ADMIN_EMAIL, $hash, UserRole::Admin);
        $this->seedUser('Dev User', self::USER_EMAIL, $hash, UserRole::User);
    }

    private function seedUser(string $name, string $email, string $passwordHash, UserRole $role): void
    {
        DB::transaction(function () use ($name, $email, $passwordHash, $role): void {
            if (User::query()->where('email', $email)->exists()) {
                $this->command?->warn("Skipped existing account: {$email}");

                return;
            }

            $user = new User(['name' => $name, 'email' => $email]);
            $user->forceFill([
                'password' => $passwordHash,
                'role' => $role,
                'email_verified_at' => now(),
            ])->save();

            $user->profile()->create([]);

            $this->command?->info("Created {$role->value} account: {$email}");
        });
    }
}
