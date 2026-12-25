<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_codes', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->text('encrypted_code');
            $table->char('code_hash', 64);
            $table->date('local_date');
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE attendance_codes ADD CONSTRAINT attendance_codes_singleton_check CHECK (id = 1)');

        Schema::create('attendances', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            // Deliberately retain the source id and roster version without a cascading FK:
            // roster edits can replace assignment rows after attendance is recorded.
            $table->unsignedBigInteger('roster_assignment_id');
            $table->unsignedBigInteger('monthly_roster_id');
            $table->unsignedInteger('roster_version');
            $table->unsignedBigInteger('shift_occurrence_id');
            $table->string('place_key', 128);
            $table->jsonb('assignment_snapshot');
            $table->timestampTz('scheduled_starts_at');
            $table->timestampTz('scheduled_ends_at');
            $table->timestampTz('clocked_in_at')->nullable();
            $table->timestampTz('clocked_out_at')->nullable();
            $table->boolean('clock_out_estimated')->default(false);
            $table->boolean('verified')->default(false);
            $table->timestampTz('verified_at')->nullable();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('last_corrected_at')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique('roster_assignment_id');
            $table->index(['employee_id', 'scheduled_starts_at']);
            $table->index(['scheduled_ends_at', 'clocked_in_at', 'clocked_out_at']);
        });

        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('attendance_id')->constrained('attendances')->restrictOnDelete();
            $table->unsignedInteger('attendance_version');
            $table->jsonb('previous_values');
            $table->jsonb('replacement_values');
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['attendance_id', 'id']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_attendance_correction_mutation() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'attendance correction history is append-only';
            END;
            $$
            SQL);
        DB::unprepared('CREATE TRIGGER attendance_corrections_append_only BEFORE UPDATE OR DELETE ON attendance_corrections FOR EACH ROW EXECUTE FUNCTION reject_attendance_correction_mutation()');
        DB::statement('ALTER TABLE attendances ADD CONSTRAINT attendances_clock_order_check CHECK (clocked_out_at IS NULL OR (clocked_in_at IS NOT NULL AND clocked_out_at > clocked_in_at))');
        DB::statement('ALTER TABLE attendances ADD CONSTRAINT attendances_version_check CHECK (version > 0)');

        Schema::create('attendance_absences', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->unsignedBigInteger('roster_assignment_id')->unique();
            $table->unsignedBigInteger('monthly_roster_id');
            $table->unsignedInteger('roster_version');
            $table->unsignedBigInteger('shift_occurrence_id');
            $table->string('place_key', 128);
            $table->jsonb('assignment_snapshot');
            $table->foreignId('reported_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('reported_at')->useCurrent();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_absences');
        Schema::dropIfExists('attendance_corrections');
        DB::unprepared('DROP FUNCTION IF EXISTS reject_attendance_correction_mutation()');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('attendance_codes');
    }
};
