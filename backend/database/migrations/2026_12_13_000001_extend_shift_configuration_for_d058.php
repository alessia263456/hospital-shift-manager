<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shift_definitions', function (Blueprint $table): void {
            $table->foreignId('created_by_user_id')->nullable()->change();
        });
        Schema::table('shift_definition_versions', function (Blueprint $table): void {
            $table->foreignId('created_by_user_id')->nullable()->change();
        });
        DB::statement('ALTER TABLE shift_definition_versions DROP CONSTRAINT shift_definition_versions_effective_unique');
        DB::statement('ALTER TABLE shift_staffing_requirements DROP CONSTRAINT shift_staffing_requirements_count_check');
        DB::statement('ALTER TABLE shift_staffing_requirements ADD CONSTRAINT shift_staffing_requirements_count_check CHECK (required_count >= 0)');

        Schema::create('shift_staffing_requirement_qualifications', function (Blueprint $table): void {
            $table->foreignId('shift_staffing_requirement_id')->constrained('shift_staffing_requirements')->restrictOnDelete();
            $table->foreignId('qualification_id')->constrained('qualifications')->restrictOnDelete();
            $table->primary(['shift_staffing_requirement_id', 'qualification_id'], 'shift_requirement_qualifications_pk');
        });

        Schema::create('shift_occurrences', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->date('roster_date');
            $table->foreignId('shift_definition_id')->constrained('shift_definitions')->restrictOnDelete();
            $table->foreignId('shift_definition_version_id')->constrained('shift_definition_versions')->restrictOnDelete();
            $table->string('status', 16)->default('draft');
            $table->timestampsTz();
            $table->unique(['roster_date', 'shift_definition_id'], 'shift_occurrences_date_definition_unique');
            $table->index(['roster_date', 'status']);
        });
        DB::statement("ALTER TABLE shift_occurrences ADD CONSTRAINT shift_occurrences_status_check CHECK (status IN ('draft', 'published'))");

        Schema::create('shift_occurrence_places', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('shift_occurrence_id')->constrained('shift_occurrences')->restrictOnDelete();
            $table->foreignId('professional_role_id')->constrained('professional_roles')->restrictOnDelete();
            $table->unsignedSmallInteger('place_number');
            $table->foreignId('shift_staffing_requirement_id')->constrained('shift_staffing_requirements')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(['shift_occurrence_id', 'professional_role_id', 'place_number'], 'shift_occurrence_place_number_unique');
        });
        DB::statement('ALTER TABLE shift_occurrence_places ADD CONSTRAINT shift_occurrence_places_number_check CHECK (place_number > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_occurrence_places');
        Schema::dropIfExists('shift_occurrences');
        Schema::dropIfExists('shift_staffing_requirement_qualifications');
        DB::statement('ALTER TABLE shift_staffing_requirements DROP CONSTRAINT shift_staffing_requirements_count_check');
        DB::statement('ALTER TABLE shift_staffing_requirements ADD CONSTRAINT shift_staffing_requirements_count_check CHECK (required_count > 0)');
        DB::statement('ALTER TABLE shift_definition_versions ADD CONSTRAINT shift_definition_versions_effective_unique UNIQUE (shift_definition_id, effective_from)');
        Schema::table('shift_definition_versions', function (Blueprint $table): void {
            $table->foreignId('created_by_user_id')->nullable(false)->change();
        });
        Schema::table('shift_definitions', function (Blueprint $table): void {
            $table->foreignId('created_by_user_id')->nullable(false)->change();
        });
    }
};
