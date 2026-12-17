<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('monthly_rosters', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->date('roster_month');
            $table->string('status', 16)->default('empty');
            $table->unsignedInteger('version')->default(0);
            $table->boolean('is_stale')->default(false);
            $table->string('input_fingerprint', 64)->nullable();
            $table->jsonb('vacancies')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('findings')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique('roster_month');
        });
        DB::statement("ALTER TABLE monthly_rosters ADD CONSTRAINT monthly_rosters_status_check CHECK (status IN ('empty', 'draft', 'published'))");
        DB::statement('ALTER TABLE monthly_rosters ADD CONSTRAINT monthly_rosters_month_first_day_check CHECK (EXTRACT(DAY FROM roster_month) = 1)');

        Schema::create('roster_generation_runs', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('monthly_roster_id')->constrained('monthly_rosters')->restrictOnDelete();
            $table->unsignedInteger('run_number');
            $table->string('input_fingerprint', 64);
            $table->string('solver_identity', 128);
            $table->string('solver_status', 16);
            $table->boolean('optimality_proven');
            $table->boolean('context_complete');
            $table->unsignedInteger('elapsed_ms');
            $table->jsonb('vacancies');
            $table->jsonb('findings');
            $table->jsonb('provenance');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['monthly_roster_id', 'run_number']);
        });

        Schema::create('roster_assignments', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('monthly_roster_id')->constrained('monthly_rosters')->restrictOnDelete();
            $table->foreignId('shift_occurrence_id')->constrained('shift_occurrences')->restrictOnDelete();
            $table->string('place_key', 128);
            $table->foreignId('employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->string('source', 16);
            $table->timestampsTz();
            $table->unique(['monthly_roster_id', 'place_key']);
            $table->index(['shift_occurrence_id', 'place_key']);
        });
        DB::statement("ALTER TABLE roster_assignments ADD CONSTRAINT roster_assignments_source_check CHECK (source IN ('generated', 'manual', 'preserved'))");

        Schema::create('roster_assignment_history', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('monthly_roster_id')->constrained('monthly_rosters')->restrictOnDelete();
            $table->foreignId('shift_occurrence_id')->constrained('shift_occurrences')->restrictOnDelete();
            $table->string('place_key', 128);
            $table->foreignId('previous_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('current_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->foreignId('changed_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('source', 16);
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('roster_conflict_previews', function (Blueprint $table): void {
            $table->uuid('token')->primary();
            $table->foreignId('current_roster_id')->constrained('monthly_rosters')->restrictOnDelete();
            $table->foreignId('following_roster_id')->constrained('monthly_rosters')->restrictOnDelete();
            $table->string('place_key', 128);
            $table->foreignId('current_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->jsonb('following_assignments');
            $table->unsignedInteger('current_version');
            $table->unsignedInteger('following_version');
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_assignment_history');
        Schema::dropIfExists('roster_conflict_previews');
        Schema::dropIfExists('roster_assignments');
        Schema::dropIfExists('roster_generation_runs');
        Schema::dropIfExists('monthly_rosters');
    }
};
