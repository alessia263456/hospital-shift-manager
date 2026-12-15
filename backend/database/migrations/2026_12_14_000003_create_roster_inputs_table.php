<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roster_inputs', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('roster_date');
            $table->string('mark', 2);
            $table->timestampsTz();
            $table->unique(['employee_id', 'roster_date'], 'roster_inputs_employee_date_unique');
            $table->index(['roster_date', 'employee_id'], 'roster_inputs_date_employee_idx');
        });

        DB::statement("ALTER TABLE roster_inputs ADD CONSTRAINT roster_inputs_mark_check CHECK (mark IN ('C', 'L', 'E', 'PD', 'PA', 'PN'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('roster_inputs');
    }
};
