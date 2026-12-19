<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roster_assignments', function (Blueprint $table): void {
            $table->boolean('is_overage')->default(false);
            $table->unsignedBigInteger('overage_requirement_id')->nullable();
        });
        Schema::table('monthly_rosters', function (Blueprint $table): void {
            $table->boolean('generation_result_cleared')->default(false);
        });

        Schema::create('roster_revisions', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('monthly_roster_id')->unique()->constrained('monthly_rosters')->restrictOnDelete();
            $table->unsignedInteger('base_version');
            $table->jsonb('assignments')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('inputs')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('findings')->default(DB::raw("'{}'::jsonb"));
            $table->jsonb('actions')->default(DB::raw("'[]'::jsonb"));
            $table->timestampsTz();
        });

        Schema::create('roster_manual_actions', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('monthly_roster_id')->constrained('monthly_rosters')->restrictOnDelete();
            $table->foreignId('revision_id')->nullable()->constrained('roster_revisions')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->jsonb('before_state');
            $table->jsonb('after_state');
            $table->timestampTz('undone_at')->nullable();
            $table->timestampsTz();
            $table->index(['monthly_roster_id', 'revision_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_manual_actions');
        Schema::dropIfExists('roster_revisions');
        Schema::table('roster_assignments', function (Blueprint $table): void {
            $table->dropColumn(['is_overage', 'overage_requirement_id']);
        });
        Schema::table('monthly_rosters', function (Blueprint $table): void {
            $table->dropColumn('generation_result_cleared');
        });
    }
};
