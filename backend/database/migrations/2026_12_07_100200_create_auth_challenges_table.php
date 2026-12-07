<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // SHA-256 of the raw challenge token.
            $table->char('token_hash', 64)->unique();

            $table->bigInteger('auth_version');
            $table->string('purpose', 32);
            $table->smallInteger('attempts')->default(0);

            $table->timestampTz('created_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();

            $table->index('user_id');
        });

        DB::statement(
            'ALTER TABLE auth_challenges
             ADD CONSTRAINT auth_challenges_hash_check
             CHECK (token_hash COLLATE "C" ~ \'^[a-f0-9]{64}$\')'
        );

        DB::statement(
            'ALTER TABLE auth_challenges
             ADD CONSTRAINT auth_challenges_auth_version_check
             CHECK (auth_version >= 0)'
        );

        DB::statement(
            'ALTER TABLE auth_challenges
             ADD CONSTRAINT auth_challenges_purpose_check
             CHECK (purpose COLLATE "C" = \'two_factor_login\')'
        );

        // Must match App\Models\AuthChallenge::MAX_ATTEMPTS.
        DB::statement(
            'ALTER TABLE auth_challenges
             ADD CONSTRAINT auth_challenges_attempts_check
             CHECK (attempts BETWEEN 0 AND 5)'
        );

        DB::statement(
            'ALTER TABLE auth_challenges
             ADD CONSTRAINT auth_challenges_expires_at_check
             CHECK (expires_at > created_at)'
        );

        DB::statement(
            'ALTER TABLE auth_challenges
             ADD CONSTRAINT auth_challenges_consumed_at_check
             CHECK (consumed_at IS NULL OR consumed_at >= created_at)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_challenges');
    }
};
