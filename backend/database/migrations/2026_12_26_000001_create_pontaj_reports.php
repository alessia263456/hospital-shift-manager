<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pontaj_reports', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->date('report_month')->unique();
            $table->string('status', 24)->default('preparation');
            $table->unsignedInteger('current_version')->default(0);
            $table->foreignId('last_actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['report_month', 'status']);
        });
        Schema::create('pontaj_report_versions', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('pontaj_report_id')->constrained('pontaj_reports')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 24);
            $table->jsonb('snapshot');
            $table->char('source_fingerprint', 64);
            $table->foreignId('submitted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('submitted_at');
            $table->foreignId('returned_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('returned_at')->nullable();
            $table->text('return_reason')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['pontaj_report_id', 'version']);
            $table->index(['pontaj_report_id', 'status']);
        });
        Schema::create('pontaj_report_returns', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('pontaj_report_version_id')->constrained('pontaj_report_versions')->restrictOnDelete();
            $table->foreignId('returned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('returned_at');
            $table->text('reason');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['pontaj_report_version_id', 'id']);
        });
        Schema::create('pontaj_report_approvals', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('pontaj_report_version_id')->unique()->constrained('pontaj_report_versions')->restrictOnDelete();
            $table->foreignId('approved_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at');
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_pontaj_version_mutation() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'pontaj report versions are immutable';
            END;
            $$
            SQL);
        DB::unprepared('CREATE TRIGGER pontaj_report_versions_immutable BEFORE UPDATE OR DELETE ON pontaj_report_versions FOR EACH ROW EXECUTE FUNCTION reject_pontaj_version_mutation()');
        DB::statement("ALTER TABLE pontaj_reports ADD CONSTRAINT pontaj_reports_status_check CHECK (status IN ('preparation', 'submitted', 'returned', 'approved'))");
        DB::statement("ALTER TABLE pontaj_report_versions ADD CONSTRAINT pontaj_report_versions_status_check CHECK (status IN ('submitted', 'resubmitted'))");
        DB::statement('ALTER TABLE pontaj_report_versions ADD CONSTRAINT pontaj_report_versions_version_check CHECK (version > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pontaj_report_approvals');
        Schema::dropIfExists('pontaj_report_returns');
        Schema::dropIfExists('pontaj_report_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS reject_pontaj_version_mutation()');
        Schema::dropIfExists('pontaj_reports');
    }
};
