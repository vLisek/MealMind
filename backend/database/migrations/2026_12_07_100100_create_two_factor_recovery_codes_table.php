<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('two_factor_recovery_codes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // SHA-256 of the normalized code.
            $table->char('code_hash', 64);

            $table->timestampTz('created_at');
            $table->timestampTz('used_at')->nullable();

            $table->index('user_id');
            $table->unique(['user_id', 'code_hash']);
        });

        DB::statement(
            'ALTER TABLE two_factor_recovery_codes
             ADD CONSTRAINT two_factor_recovery_codes_hash_check
             CHECK (code_hash COLLATE "C" ~ \'^[a-f0-9]{64}$\')'
        );

        DB::statement(
            'ALTER TABLE two_factor_recovery_codes
             ADD CONSTRAINT two_factor_recovery_codes_used_at_check
             CHECK (used_at IS NULL OR used_at >= created_at)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('two_factor_recovery_codes');
    }
};
