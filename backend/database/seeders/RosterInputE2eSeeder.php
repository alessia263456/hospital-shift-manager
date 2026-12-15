<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\ProfessionalRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class RosterInputE2eSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || config('database.connections.pgsql.host') !== 'postgres-test') {
            throw new RuntimeException('Roster-input browser fixtures require the isolated PostgreSQL test service.');
        }

        $password = env('E2E_HEAD_NURSE_PASSWORD');
        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set the isolated browser-test password before seeding fixtures.');
        }

        User::query()->create([
            'name' => 'Head Nurse E2E',
            'email' => 'head-nurse-e2e@example.test',
            'password' => Hash::make($password),
            'application_role' => 'head_nurse',
        ]);

        $employeeUser = User::query()->create([
            'name' => 'Employee E2E',
            'email' => 'employee-e2e@example.test',
            'password' => Hash::make(Str::random(64)),
            'application_role' => 'employee',
        ]);
        $role = ProfessionalRole::query()->where('code', 'asistent-medical')->firstOrFail();
        Employee::query()->create(['user_id' => $employeeUser->id, 'professional_role_id' => $role->id]);

        DB::table('holiday_calendar_years')->insert(['year' => (int) now()->format('Y'), 'refreshed_at' => now()]);
    }
}
