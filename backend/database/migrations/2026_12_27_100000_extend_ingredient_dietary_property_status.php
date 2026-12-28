<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE ingredient_dietary_properties
            DROP CONSTRAINT ingredient_dietary_properties_status_check,
            ADD CONSTRAINT ingredient_dietary_properties_status_check
            CHECK (status IN ('present', 'absent', 'may_contain', 'unknown'))
        ");
    }

    public function down(): void
    {
        // PostgreSQL rejects the rollback while any may_contain assessments remain.
        DB::statement("
            ALTER TABLE ingredient_dietary_properties
            DROP CONSTRAINT ingredient_dietary_properties_status_check,
            ADD CONSTRAINT ingredient_dietary_properties_status_check
            CHECK (status IN ('present', 'absent', 'unknown'))
        ");
    }
};
