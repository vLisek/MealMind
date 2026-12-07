<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_two_factors', function (Blueprint $table) {
            $table->foreignId('user_id')
                ->primary()
                ->constrained('users')
                ->cascadeOnDelete();

            // Encrypted with APP_KEY (Laravel "encrypted" cast).
            $table->text('secret');

            $table->timestampTz('setup_expires_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->bigInteger('last_used_step')->nullable();

            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');
        });

        DB::statement(
            'ALTER TABLE user_two_factors
             ADD CONSTRAINT user_two_factors_last_used_step_check
             CHECK (last_used_step IS NULL OR last_used_step >= 0)'
        );

        // A pending setup always has an expiry; a confirmed one never does.
        DB::statement(
            'ALTER TABLE user_two_factors
             ADD CONSTRAINT user_two_factors_state_check
             CHECK ((confirmed_at IS NULL) <> (setup_expires_at IS NULL))'
        );

        DB::statement(
            'ALTER TABLE user_two_factors
             ADD CONSTRAINT user_two_factors_secret_check
             CHECK (secret <> \'\')'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('user_two_factors');
    }
};
