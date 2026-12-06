<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_refresh_tokens', function (Blueprint $table) {
            $table->id();

            $table->foreignUuid('session_id')
                ->constrained('auth_sessions')
                ->cascadeOnDelete();

            $table->char('token_hash', 64)->unique();

            $table->timestampTz('created_at');
            $table->timestampTz('used_at')->nullable();

            $table->index('session_id');
        });

        DB::statement(
            'CREATE UNIQUE INDEX auth_refresh_tokens_one_unused_per_session
             ON auth_refresh_tokens (session_id)
             WHERE used_at IS NULL'
        );

        DB::statement(
            'ALTER TABLE auth_refresh_tokens
             ADD CONSTRAINT auth_refresh_tokens_hash_check
             CHECK (token_hash COLLATE "C" ~ \'^[a-f0-9]{64}$\')'
        );

        DB::statement(
            'ALTER TABLE auth_refresh_tokens
             ADD CONSTRAINT auth_refresh_tokens_used_at_check
             CHECK (used_at IS NULL OR used_at >= created_at)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('auth_refresh_tokens');
    }
};
