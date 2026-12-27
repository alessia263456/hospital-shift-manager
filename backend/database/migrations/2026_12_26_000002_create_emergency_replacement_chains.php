<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_replacement_chains', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('classified_absence_id')->constrained('classified_absences')->restrictOnDelete();
            $table->foreignId('classified_absence_assignment_id')->constrained('classified_absence_assignments')->restrictOnDelete();
            $table->foreignId('started_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 24)->default('offered');
            $table->unsignedInteger('current_position')->default(1);
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->index(['classified_absence_assignment_id', 'status']);
            $table->index(['classified_absence_id', 'id']);
        });
        Schema::create('emergency_replacement_offers', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('emergency_replacement_chain_id')->constrained('emergency_replacement_chains')->restrictOnDelete();
            $table->foreignId('candidate_employee_id')->constrained('employees')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->string('state', 16)->default('queued');
            $table->timestampTz('offered_at')->nullable();
            $table->timestampTz('deadline_at')->nullable();
            $table->timestampTz('responded_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('invalidation_reason', 500)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique(['emergency_replacement_chain_id', 'position']);
            $table->index(['state', 'deadline_at']);
            $table->index(['candidate_employee_id', 'state']);
        });
        Schema::create('emergency_replacement_history', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('emergency_replacement_chain_id')->constrained('emergency_replacement_chains')->restrictOnDelete();
            $table->foreignId('emergency_replacement_offer_id')->nullable()->constrained('emergency_replacement_offers')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('event', 32);
            $table->jsonb('details')->default('{}');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['emergency_replacement_chain_id', 'id']);
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_emergency_replacement_history_mutation() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'emergency replacement history is append-only';
            END;
            $$
            SQL);
        DB::unprepared('CREATE TRIGGER emergency_replacement_history_append_only BEFORE UPDATE OR DELETE ON emergency_replacement_history FOR EACH ROW EXECUTE FUNCTION reject_emergency_replacement_history_mutation()');
        DB::statement("ALTER TABLE emergency_replacement_chains ADD CONSTRAINT emergency_replacement_chains_status_check CHECK (status IN ('offered', 'awaiting_head_nurse', 'filled', 'exhausted'))");
        DB::statement('ALTER TABLE emergency_replacement_chains ADD CONSTRAINT emergency_replacement_chains_version_check CHECK (version > 0 AND current_position > 0)');
        DB::statement("ALTER TABLE emergency_replacement_offers ADD CONSTRAINT emergency_replacement_offers_state_check CHECK (state IN ('queued', 'offered', 'accepted', 'declined', 'expired', 'invalid', 'approved', 'rejected'))");
        DB::statement('ALTER TABLE emergency_replacement_offers ADD CONSTRAINT emergency_replacement_offers_version_check CHECK (version > 0 AND position > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_replacement_history');
        Schema::dropIfExists('emergency_replacement_offers');
        Schema::dropIfExists('emergency_replacement_chains');
        DB::unprepared('DROP FUNCTION IF EXISTS reject_emergency_replacement_history_mutation()');
    }
};
