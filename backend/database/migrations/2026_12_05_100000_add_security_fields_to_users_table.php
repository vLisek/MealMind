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
     * Najpierw sprawdza kolizje adresów e-mail po normalizacji. Jeśli jakieś
     * istnieją, migracja przerywa się bez żadnej zmiany w bazie — konta nie są
     * usuwane ani scalane automatycznie.
     */
    public function up(): void
    {
        $collisions = DB::select(
            'SELECT lower(btrim(email)) AS normalized, array_agg(id ORDER BY id) AS ids
             FROM users
             GROUP BY lower(btrim(email))
             HAVING count(*) > 1'
        );

        if ($collisions !== []) {
            $details = array_map(
                fn (object $row): string => 'id '.trim($row->ids, '{}'),
                $collisions
            );

            throw new RuntimeException(
                'Cannot normalize user emails: colliding accounts found ('
                .implode('; ', $details).'). Resolve them manually and re-run the migration.'
            );
        }

        DB::statement('UPDATE users SET email = lower(btrim(email)) WHERE email <> lower(btrim(email))');

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('password');
            $table->bigInteger('auth_version')->default(0)->after('role');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('user', 'admin'))");
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_auth_version_check CHECK (auth_version >= 0)');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_normalized_check CHECK (email = lower(btrim(email)))');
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
};
