<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_head_nurse_head_doctor_and_admin_can_view_the_full_directory(): void
    {
        $this->getJson('/api/employees')->assertUnauthorized();

        foreach (['employee', 'head_nurse', 'head_doctor', 'admin'] as $role) {
            $user = $this->user($role);
            $response = $this->actingAs($user)->getJson('/api/employees');

            if ($role === 'employee') {
                $response->assertForbidden();
            } else {
                $response->assertOk()->assertJsonPath('data', []);
            }
        }
    }

    public function test_directory_includes_only_approved_staff_fields_and_related_records(): void
    {
        $admin = $this->user('admin');
        $employeeUser = $this->user('employee', 'Maria Popescu', 'maria@example.test');
        $roleId = $this->professionalRole('assistant', 'Asistent medical');
        $employeeId = $this->employee($employeeUser, $roleId);
        $qualificationId = DB::table('qualifications')->where('code', 'head_nurse_substitute')->value('id');
        DB::table('employee_qualifications')->insert([
            'employee_id' => $employeeId,
            'qualification_id' => $qualificationId,
            'assigned_by_user_id' => $admin->id,
        ]);
        $contractId = DB::table('employee_contracts')->insertGetId([
            'employee_id' => $employeeId,
            'weekly_hours' => 40,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        $profile = [
            'id' => $employeeId,
            'name' => 'Maria Popescu',
            'email' => 'maria@example.test',
            'application_role' => 'employee',
            'shift_premium_eligible' => false,
            'professional_role' => [
                'id' => $roleId,
                'code' => 'assistant',
                'name' => 'Asistent medical',
            ],
            'qualifications' => [[
                'id' => $qualificationId,
                'code' => 'head_nurse_substitute',
                'name' => 'Înlocuitor asistentă șefă',
            ]],
            'contracts' => [[
                'id' => $contractId,
                'weekly_hours' => '40.00',
                'effective_from' => '2026-01-01',
                'effective_to' => null,
            ]],
        ];

        $this->actingAs($admin)->getJson('/api/employees')->assertOk()->assertExactJson([
            'data' => [$profile],
        ]);

        $this->getJson("/api/employees/{$employeeId}")->assertOk()->assertExactJson([
            'data' => $profile,
        ]);
    }

    private function user(string $role, string $name = 'Staff test', ?string $email = null): User
    {
        $user = User::factory()->make(['name' => $name, 'email' => $email ?? fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }

    private function professionalRole(string $code, string $name): int
    {
        return DB::table('professional_roles')->insertGetId(['code' => $code, 'name' => $name]);
    }

    private function employee(User $user, int $professionalRoleId): int
    {
        return DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'professional_role_id' => $professionalRoleId,
        ]);
    }
}
