<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classified_absence_assignments', function (Blueprint $table): void {
            $table->boolean('replacement_not_needed')->default(false);
            $table->foreignId('replacement_decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('replacement_decided_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('classified_absence_assignments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('replacement_decided_by_user_id');
            $table->dropColumn(['replacement_not_needed', 'replacement_decided_at']);
        });
    }
};
