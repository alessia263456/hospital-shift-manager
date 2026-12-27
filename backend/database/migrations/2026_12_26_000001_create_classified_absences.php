<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classified_absences', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 16)->default('active');
            $table->timestampsTz();
            $table->index(['employee_id', 'status']);
        });
        Schema::create('classified_absence_days', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('classified_absence_id')->constrained('classified_absences')->restrictOnDelete();
            $table->date('absence_date');
            $table->string('classification', 3);
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 16)->default('active');
            $table->timestampsTz();
            $table->unique(['classified_absence_id', 'absence_date']);
            $table->index(['absence_date', 'status']);
        });
        Schema::create('classified_absence_assignments', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('classified_absence_id')->constrained('classified_absences')->restrictOnDelete();
            $table->foreignId('classified_absence_day_id')->constrained('classified_absence_days')->restrictOnDelete();
            // These source IDs deliberately have no cascading roster foreign keys.
            $table->unsignedBigInteger('roster_assignment_id');
            $table->unsignedBigInteger('monthly_roster_id');
            $table->unsignedInteger('roster_version');
            $table->unsignedBigInteger('shift_occurrence_id');
            $table->string('place_key', 128);
            $table->date('roster_date');
            $table->foreignId('original_employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('effective_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->unsignedBigInteger('assignment_history_id')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->jsonb('assignment_snapshot');
            $table->timestampsTz();
            $table->unique(['classified_absence_day_id', 'roster_assignment_id']);
            $table->index(['roster_date', 'roster_assignment_id']);
        });
        Schema::create('classified_absence_history', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('classified_absence_id')->constrained('classified_absences')->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 24);
            $table->jsonb('changes');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['classified_absence_id', 'id']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_classified_absence_history_mutation() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'classified absence history is append-only';
            END;
            $$
            SQL);
        DB::unprepared('CREATE TRIGGER classified_absence_history_append_only BEFORE UPDATE OR DELETE ON classified_absence_history FOR EACH ROW EXECUTE FUNCTION reject_classified_absence_history_mutation()');
        Schema::table('attendance_absences', function (Blueprint $table): void {
            $table->unsignedBigInteger('classified_absence_id')->nullable()->index();
            $table->unsignedBigInteger('classified_absence_day_id')->nullable()->index();
        });
        DB::statement("ALTER TABLE classified_absences ADD CONSTRAINT classified_absences_version_check CHECK (version > 0), ADD CONSTRAINT classified_absences_status_check CHECK (status IN ('active', 'cancelled'))");
        DB::statement("ALTER TABLE classified_absence_days ADD CONSTRAINT classified_absence_days_classification_check CHECK (classification IN ('CO', 'CM', 'E', 'Ab.')), ADD CONSTRAINT classified_absence_days_version_check CHECK (version > 0), ADD CONSTRAINT classified_absence_days_status_check CHECK (status IN ('active', 'cancelled'))");
        DB::statement('ALTER TABLE classified_absence_assignments ADD CONSTRAINT classified_absence_assignments_version_check CHECK (version > 0)');
    }

    public function down(): void
    {
        Schema::table('attendance_absences', function (Blueprint $table): void {
            $table->dropColumn(['classified_absence_id', 'classified_absence_day_id']);
        });
        Schema::dropIfExists('classified_absence_history');
        Schema::dropIfExists('classified_absence_assignments');
        Schema::dropIfExists('classified_absence_days');
        Schema::dropIfExists('classified_absences');
        DB::unprepared('DROP FUNCTION IF EXISTS reject_classified_absence_history_mutation()');
    }
};
