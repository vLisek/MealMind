<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredient_dietary_property_corrections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assessment_id')->constrained('ingredient_dietary_properties')->cascadeOnDelete();
            $table->index('assessment_id');
            $table->jsonb('previous_assessment');
            $table->jsonb('corrected_assessment');
            $table->text('reason');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        // Laravel rolls back each migration separately, so check before the first destructive step.
        DB::statement('LOCK TABLE ingredient_dietary_properties, ingredient_dietary_property_corrections IN ACCESS EXCLUSIVE MODE');
        if (DB::table('ingredient_dietary_properties')->where('status', 'may_contain')->exists()) {
            throw new RuntimeException('Dietary assessment rollback blocked: may_contain assessments still exist.');
        }
        if (DB::table('ingredient_dietary_property_corrections')->exists()) {
            throw new RuntimeException('Dietary assessment rollback blocked: correction history still exists.');
        }

        Schema::dropIfExists('ingredient_dietary_property_corrections');
    }
};
