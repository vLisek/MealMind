<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Obsługiwany format adresu e-mail: znaki ASCII (0x21-0x7E) bez białych
     * znaków i bez wielkich liter. Normalizacja (PHP) usuwa otaczające białe
     * znaki (także Unicode) i zamienia litery na małe; to samo gwarantuje
     * ograniczenie CHECK w PostgreSQL, niezależnie od kolacji bazy.
     *
     * Najpierw sprawdza kolizje i nieobsługiwane adresy. Jeśli jakieś istnieją,
     * migracja przerywa się bez żadnej zmiany w bazie — konta nie są usuwane
     * ani scalane automatycznie.
     */
    public function up(): void
    {
        $normalized = [];
        $unsupported = [];

        DB::table('users')->select(['id', 'email'])->orderBy('id')->each(
            function (object $row) use (&$normalized, &$unsupported): void {
                $email = $this->normalizeEmail((string) $row->email);

                if (preg_match('/\A[\x21-\x7E]+\z/', $email) !== 1) {
                    $unsupported[] = $row->id;

                    return;
                }

                $normalized[$email][] = $row->id;
            }
        );

        $collisions = array_filter($normalized, fn (array $ids): bool => count($ids) > 1);

        if ($unsupported !== [] || $collisions !== []) {
            $problems = [];

            if ($collisions !== []) {
                $problems[] = 'colliding accounts (ids: '
                    .implode('; ', array_map(fn (array $ids): string => implode(',', $ids), $collisions)).')';
            }

            if ($unsupported !== []) {
                $problems[] = 'accounts with unsupported email format (ids: '.implode(',', $unsupported).')';
            }

            throw new RuntimeException(
                'Cannot normalize user emails: '.implode(' and ', $problems)
                .'. Resolve them manually and re-run the migration.'
            );
        }

        foreach ($normalized as $email => $ids) {
            DB::table('users')->where('id', $ids[0])->where('email', '<>', $email)->update(['email' => $email]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('password');
            $table->bigInteger('auth_version')->default(0)->after('role');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('user', 'admin'))");
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_auth_version_check CHECK (auth_version >= 0)');
        DB::statement(
            "ALTER TABLE users ADD CONSTRAINT users_email_normalized_check CHECK (email COLLATE \"C\" ~ '^[\\x21-\\x7E]+$' AND email COLLATE \"C\" !~ '[A-Z]')"
        );
    }

    /**
     * Reverse the migrations.
     *
     * Znormalizowane adresy e-mail nie są przywracane do poprzedniej postaci.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_email_normalized_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_auth_version_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'auth_version']);
        });
    }

    /**
     * Ta sama reguła co mutator `User::email` (utrzymywana równolegle,
     * migracje nie zależą od kodu aplikacji; zgodność pilnuje test).
     */
    public function normalizeEmail(string $email): string
    {
        $trimmed = preg_replace('/^[\p{Z}\s\p{Cc}\p{Cf}]+|[\p{Z}\s\p{Cc}\p{Cf}]+$/u', '', $email) ?? trim($email);

        return mb_strtolower($trimmed);
    }
};
