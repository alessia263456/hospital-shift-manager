<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->exists()) {
            throw new RuntimeException('Cannot add application roles: the users table must be empty. Existing accounts were left unchanged.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('application_role', 32);
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_application_role_check CHECK (application_role IN ('employee', 'head_nurse', 'head_doctor', 'admin'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_application_role_check');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('application_role');
        });
    }
};
