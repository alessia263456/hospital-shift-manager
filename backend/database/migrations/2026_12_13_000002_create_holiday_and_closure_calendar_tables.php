<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('holiday_calendar_years', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->timestampTz('refreshed_at');
        });

        Schema::create('legal_holidays', function (Blueprint $table): void {
            $table->date('holiday_date')->primary();
            $table->unsignedSmallInteger('year');
            $table->string('name');
            $table->string('provider_name');
            $table->foreign('year')->references('year')->on('holiday_calendar_years')->cascadeOnDelete();
            $table->index('year');
        });

        Schema::create('hospital_closure_periods', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->date('start_date');
            $table->date('end_date');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE hospital_closure_periods ADD CONSTRAINT hospital_closure_periods_dates_check CHECK (end_date >= start_date)');
        DB::statement("ALTER TABLE hospital_closure_periods ADD CONSTRAINT hospital_closure_periods_no_overlap EXCLUDE USING gist (daterange(start_date, end_date, '[]') WITH &&)");
    }

    public function down(): void
    {
        Schema::dropIfExists('hospital_closure_periods');
        Schema::dropIfExists('legal_holidays');
        Schema::dropIfExists('holiday_calendar_years');
    }
};
