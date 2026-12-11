<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffProfileManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_head_nurse_and_admin_can_update_professional_role_and_qualifications(): void
    {
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        $newRoleId = $this->professionalRole('brancardier', 'Brancardier');
        $qualificationId = DB::table('qualifications')->insertGetId([
            'code' => 'head_nurse_substitute',
            'name' => 'Înlocuitor asistentă șefă',
        ]);

        foreach (['head_nurse', 'admin'] as $role) {
            $editor = $this->user($role);
            $this->actingAs($editor)->patchJson("/api/employees/{$target['employee_id']}", [
                'professional_role_id' => $newRoleId,
                'qualification_ids' => [$qualificationId],
            ])->assertOk()->assertJsonPath('data.professional_role.id', $newRoleId)
                ->assertJsonPath('data.qualifications.0.id', $qualificationId);

            $this->assertSame('employee', DB::table('users')->where('id', $target['user']->id)->value('application_role'));
            $this->assertDatabaseHas('employee_qualifications', [
                'employee_id' => $target['employee_id'],
                'qualification_id' => $qualificationId,
                'assigned_by_user_id' => $editor->id,
            ]);
        }
    }

    public function test_head_doctor_employee_and_unauthenticated_users_cannot_edit_profiles(): void
    {
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        $roleId = $this->professionalRole('assistant', 'Asistent medical');
        $this->getJson("/api/employees/{$target['employee_id']}")->assertUnauthorized();

        foreach (['head_doctor', 'employee'] as $role) {
            $this->actingAs($this->user($role))
                ->patchJson("/api/employees/{$target['employee_id']}", [
                    'professional_role_id' => $roleId,
                    'qualification_ids' => [],
                ])->assertForbidden();
        }
    }

    public function test_profile_edit_validates_role_and_qualification_ids(): void
    {
        $admin = $this->user('admin');
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');

        $this->actingAs($admin)->patchJson("/api/employees/{$target['employee_id']}", [
            'professional_role_id' => 99999,
            'qualification_ids' => [99999],
        ])->assertUnprocessable()->assertJsonValidationErrors(['professional_role_id', 'qualification_ids.0']);
    }

    /** @return array{user: User, employee_id: int} */
    private function employee(string $role, string $name, string $email): array
    {
        $user = $this->user($role, $name, $email);
        $professionalRoleId = $this->professionalRole('assistant', 'Asistent medical');
        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'professional_role_id' => $professionalRoleId,
        ]);

        return ['user' => $user, 'employee_id' => $employeeId];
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
        $existing = DB::table('professional_roles')->where('code', $code)->value('id');
        if ($existing) {
            return (int) $existing;
        }

        return DB::table('professional_roles')->insertGetId(['code' => $code, 'name' => $name]);
    }
}
