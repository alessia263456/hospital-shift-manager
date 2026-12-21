<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->timestampTz('removed_at')->nullable();
            $table->foreignId('removed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->index('removed_at');
        });

        Schema::create('employee_account_events', function (Blueprint $table): void {
            $table->bigInteger('id')->generatedAs()->primary();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->foreignId('actor_user_id')->constrained('users')->restrictOnDelete();
            $table->string('event_type', 32);
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['employee_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_account_events');
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropForeign(['removed_by_user_id']);
            $table->dropIndex(['removed_at']);
            $table->dropColumn(['removed_at', 'removed_by_user_id']);
        });
    }
};
