<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->bigInteger('auth_version');

            $table->timestampTz('created_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('last_refreshed_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();

            $table->string('revocation_reason', 50)->nullable();

            $table->index('user_id');
            $table->index('expires_at');
        });

        DB::statement(
            'ALTER TABLE auth_sessions
             ADD CONSTRAINT auth_sessions_auth_version_check
             CHECK (auth_version >= 0)'
        );

        DB::statement(
            'ALTER TABLE auth_sessions
             ADD CONSTRAINT auth_sessions_expiration_check
             CHECK (expires_at > created_at)'
        );

        DB::statement(
            'ALTER TABLE auth_sessions
             ADD CONSTRAINT auth_sessions_last_refreshed_at_check
             CHECK (
                 last_refreshed_at IS NULL
                 OR last_refreshed_at >= created_at
             )'
        );

        DB::statement(
            'ALTER TABLE auth_sessions
             ADD CONSTRAINT auth_sessions_revocation_check
             CHECK (
                 (revoked_at IS NULL AND revocation_reason IS NULL)
                 OR
                 (
                     revoked_at IS NOT NULL
                     AND revoked_at >= created_at
                     AND revocation_reason IS NOT NULL
                 )
             )'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_sessions');
    }
};
