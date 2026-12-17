<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monthly_rosters', function (Blueprint $table): void {
            $table->jsonb('source_provenance')->nullable();
        });
        Schema::table('roster_assignments', function (Blueprint $table): void {
            $table->string('source_label', 64)->nullable();
        });
        Schema::table('roster_assignment_history', function (Blueprint $table): void {
            $table->string('source_label', 64)->nullable();
        });

        DB::statement('ALTER TABLE roster_assignments DROP CONSTRAINT roster_assignments_source_check');
        DB::statement("ALTER TABLE roster_assignments ADD CONSTRAINT roster_assignments_source_check CHECK (source IN ('generated', 'manual', 'preserved', 'imported'))");
        DB::statement('ALTER TABLE roster_assignment_history ALTER COLUMN changed_by_user_id DROP NOT NULL');
    }

    public function down(): void
    {
        if (DB::table('roster_assignments')->where('source', 'imported')->exists()
            || DB::table('roster_assignment_history')->where('source', 'imported')->exists()) {
            throw new RuntimeException('Imported roster data must be removed before rolling back imported roster provenance.');
        }

        DB::statement('ALTER TABLE roster_assignment_history ALTER COLUMN changed_by_user_id SET NOT NULL');
        DB::statement('ALTER TABLE roster_assignments DROP CONSTRAINT roster_assignments_source_check');
        DB::statement("ALTER TABLE roster_assignments ADD CONSTRAINT roster_assignments_source_check CHECK (source IN ('generated', 'manual', 'preserved'))");
        Schema::table('monthly_rosters', function (Blueprint $table): void {
            $table->dropColumn('source_provenance');
        });
        Schema::table('roster_assignments', function (Blueprint $table): void {
            $table->dropColumn('source_label');
        });
        Schema::table('roster_assignment_history', function (Blueprint $table): void {
            $table->dropColumn('source_label');
        });
    }
};
