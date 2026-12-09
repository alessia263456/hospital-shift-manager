<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('professional_roles', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->string('code', 64)->unique();
            $table->text('name');
            $table->timestampsTz();
        });

        Schema::create('qualifications', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->string('code', 64)->unique();
            $table->text('name');
            $table->timestampsTz();
        });

        Schema::create('employees', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->foreignId('professional_role_id')->constrained('professional_roles')->restrictOnDelete();
            $table->timestampsTz();
            $table->index('professional_role_id');
        });

        Schema::create('employee_qualifications', function (Blueprint $table): void {
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('qualification_id')->constrained('qualifications')->restrictOnDelete();
            $table->foreignId('assigned_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('assigned_at')->useCurrent();
            $table->primary(['employee_id', 'qualification_id']);
            $table->index(['qualification_id', 'employee_id']);
        });

        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('employee_contracts', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->decimal('weekly_hours', 5, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE employee_contracts ADD CONSTRAINT employee_contracts_weekly_hours_check CHECK (weekly_hours > 0)');
        DB::statement('ALTER TABLE employee_contracts ADD CONSTRAINT employee_contracts_effective_dates_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        DB::statement('CREATE INDEX employee_contracts_employee_effective_from_idx ON employee_contracts (employee_id, effective_from DESC)');
        DB::statement('CREATE UNIQUE INDEX employee_contracts_one_current_idx ON employee_contracts (employee_id) WHERE effective_to IS NULL');
        DB::statement("ALTER TABLE employee_contracts ADD CONSTRAINT employee_contracts_effective_period_excl EXCLUDE USING gist (employee_id WITH =, daterange(effective_from, effective_to, '[]') WITH &&)");

        Schema::create('shift_definitions', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->string('code', 64)->unique();
            $table->text('name');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        Schema::create('shift_definition_versions', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('shift_definition_id')->constrained('shift_definitions')->restrictOnDelete();
            $table->integer('version_number');
            $table->date('effective_from');
            $table->string('day_class', 24);
            $table->time('starts_local');
            $table->time('ends_local');
            $table->boolean('ends_next_day')->default(false);
            $table->string('shift_period', 16);
            $table->boolean('is_night')->default(false);
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['shift_definition_id', 'version_number'], 'shift_definition_versions_version_unique');
            $table->unique(['shift_definition_id', 'effective_from'], 'shift_definition_versions_effective_unique');
        });

        DB::statement('ALTER TABLE shift_definition_versions ADD CONSTRAINT shift_definition_versions_number_check CHECK (version_number > 0)');
        DB::statement("ALTER TABLE shift_definition_versions ADD CONSTRAINT shift_definition_versions_day_class_check CHECK (day_class IN ('weekday', 'weekend_holiday'))");
        DB::statement("ALTER TABLE shift_definition_versions ADD CONSTRAINT shift_definition_versions_period_check CHECK (shift_period IN ('morning', 'afternoon', 'night'))");
        DB::statement('ALTER TABLE shift_definition_versions ADD CONSTRAINT shift_definition_versions_local_times_check CHECK (starts_local <> ends_local)');
        DB::statement('CREATE INDEX shift_definition_versions_effective_from_idx ON shift_definition_versions (shift_definition_id, effective_from DESC)');

        Schema::create('shift_staffing_requirements', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('shift_definition_version_id')->constrained('shift_definition_versions')->restrictOnDelete();
            $table->foreignId('professional_role_id')->constrained('professional_roles')->restrictOnDelete();
            $table->smallInteger('required_count');
            $table->foreignId('designated_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['id', 'shift_definition_version_id'], 'shift_staffing_requirements_id_version_unique');
            $table->index(['shift_definition_version_id', 'professional_role_id'], 'shift_staffing_requirements_version_role_idx');
            $table->index('designated_employee_id');
        });

        DB::statement('ALTER TABLE shift_staffing_requirements ADD CONSTRAINT shift_staffing_requirements_count_check CHECK (required_count > 0)');
        DB::statement('ALTER TABLE shift_staffing_requirements ADD CONSTRAINT shift_staffing_requirements_designated_count_check CHECK (designated_employee_id IS NULL OR required_count = 1)');
        DB::statement('CREATE UNIQUE INDEX shift_staffing_requirements_designated_unique ON shift_staffing_requirements (shift_definition_version_id, designated_employee_id) WHERE designated_employee_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_staffing_requirements');
        Schema::dropIfExists('shift_definition_versions');
        Schema::dropIfExists('shift_definitions');
        Schema::dropIfExists('employee_contracts');
        Schema::dropIfExists('employee_qualifications');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('qualifications');
        Schema::dropIfExists('professional_roles');
    }
};
