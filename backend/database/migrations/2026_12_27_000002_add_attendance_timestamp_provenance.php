<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->string('clocked_in_provenance', 24)->default('recorded');
            $table->string('clocked_out_provenance', 24)->default('recorded');
        });

        DB::table('attendances')->where('clock_out_estimated', true)->update(['clocked_out_provenance' => 'estimated']);
        DB::statement("UPDATE attendances a SET clocked_in_provenance = 'manually_corrected', clocked_out_provenance = CASE WHEN a.clock_out_estimated THEN 'estimated' ELSE 'manually_corrected' END FROM attendance_corrections c WHERE c.attendance_id = a.id AND c.attendance_version = 1 AND c.previous_values->>'clocked_in_at' IS NULL AND (c.replacement_values->>'clocked_in_at' IS NOT NULL OR c.replacement_values->>'clocked_out_at' IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table): void {
            $table->dropColumn(['clocked_in_provenance', 'clocked_out_provenance']);
        });
    }
};
