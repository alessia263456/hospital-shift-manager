<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_employee_and_account_together_with_derived_application_role(): void
    {
        $admin = $this->user('admin');
        $this->employee('head_doctor', 'Medic șef', 'existing-doctor@example.test');
        $this->employee('head_nurse', 'Asistentă șefă', 'nurse@example.test');

        foreach ([
            ['asistent-medical', 'employee'],
            ['asistenta-sefa', 'head_nurse'],
            ['medic-sef', 'head_doctor'],
        ] as [$professionalCode, $applicationRole]) {
            $beforeUsers = DB::table('users')->count();
            $beforeEmployees = DB::table('employees')->count();
            $email = "{$professionalCode}@example.test";

            $this->actingAs($admin)->postJson('/api/employees', $this->createPayload($professionalCode, $email))
                ->assertCreated()
                ->assertJsonPath('data.email', $email)
                ->assertJsonPath('data.application_role', $applicationRole)
                ->assertJsonPath('data.professional_role.code', $professionalCode);

            $this->assertSame($beforeUsers + 1, DB::table('users')->count());
            $this->assertSame($beforeEmployees + 1, DB::table('employees')->count());
            $this->assertDatabaseHas('users', ['email' => $email, 'application_role' => $applicationRole]);
            $this->assertSame(1, DB::table('employees')->whereIn('user_id', DB::table('users')->where('email', $email)->select('id'))->count());
        }
    }

    public function test_first_head_doctor_cannot_be_created_through_the_application(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->postJson('/api/employees', $this->createPayload('medic-sef', 'first-doctor@example.test'))
            ->assertConflict();

        $this->assertDatabaseMissing('users', ['email' => 'first-doctor@example.test']);
        $this->assertSame(0, DB::table('employees')->count());
    }

    public function test_duplicate_email_does_not_create_partial_employee_or_account(): void
    {
        $admin = $this->user('admin');
        $this->employee('employee', 'Existing', 'same@example.test');
        $beforeUsers = DB::table('users')->count();
        $beforeEmployees = DB::table('employees')->count();

        $this->actingAs($admin)->postJson('/api/employees', $this->createPayload('brancardier', 'same@example.test'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertSame($beforeUsers, DB::table('users')->count());
        $this->assertSame($beforeEmployees, DB::table('employees')->count());
    }

    public function test_admin_profile_edit_updates_identity_role_and_revokes_sessions_atomically(): void
    {
        $admin = $this->user('admin');
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        $this->insertSession($target['user']->id, 'target-session');
        $newEmail = 'maria.updated@example.test';

        $this->actingAs($admin)->patchJson("/api/employees/{$target['employee_id']}", [
            'name' => 'Maria Updated',
            'email' => $newEmail,
            'professional_role_id' => $this->professionalRole('asistenta-sefa', 'Asistentă șefă'),
            'qualification_ids' => [],
        ])->assertOk()->assertJsonPath('data.name', 'Maria Updated')
            ->assertJsonPath('data.email', $newEmail)
            ->assertJsonPath('data.application_role', 'head_nurse');

        $this->assertDatabaseHas('employees', ['id' => $target['employee_id'], 'user_id' => $target['user']->id]);
        $this->assertDatabaseHas('users', ['id' => $target['user']->id, 'email' => $newEmail, 'application_role' => 'head_nurse']);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
    }

    public function test_head_nurse_cannot_edit_name_email_or_grant_leadership_roles(): void
    {
        $headNurse = $this->employee('head_nurse', 'Lead', 'lead@example.test');
        $target = $this->employee('employee', 'Staff', 'staff@example.test');
        $payload = [
            'name' => 'Changed',
            'email' => 'changed@example.test',
            'professional_role_id' => $this->professionalRole('medic-sef', 'Medic șef'),
            'qualification_ids' => [],
        ];

        $this->actingAs($headNurse['user'])->patchJson("/api/employees/{$target['employee_id']}", $payload)->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $target['user']->id, 'name' => 'Staff', 'email' => 'staff@example.test']);
        $this->assertDatabaseHas('users', ['id' => $target['user']->id, 'application_role' => 'employee']);
    }

    public function test_only_head_nurse_can_change_premium_eligibility_and_profiles_expose_default(): void
    {
        $headNurse = $this->employee('head_nurse', 'Lead', 'lead-premium@example.test');
        $target = $this->employee('employee', 'Staff', 'staff-premium@example.test');
        $url = "/api/employees/{$target['employee_id']}/shift-premium";

        $this->actingAs($headNurse['user'])->getJson("/api/employees/{$target['employee_id']}")
            ->assertOk()->assertJsonPath('data.shift_premium_eligible', false);
        $this->actingAs($target['user'])->patchJson($url, ['shift_premium_eligible' => true])->assertForbidden();
        $admin = $this->user('admin');
        $this->actingAs($admin)->patchJson($url, ['shift_premium_eligible' => true])->assertForbidden();
        $doctor = $this->employee('head_doctor', 'Doctor', 'doctor-premium@example.test');
        $this->actingAs($doctor['user'])->patchJson($url, ['shift_premium_eligible' => true])->assertForbidden();

        $this->actingAs($headNurse['user'])->patchJson($url, ['shift_premium_eligible' => true])
            ->assertOk()->assertJsonPath('data.shift_premium_eligible', true);
        $this->assertDatabaseHas('employees', ['id' => $target['employee_id'], 'shift_premium_eligible' => true]);
    }

    public function test_duplicate_email_edit_is_rejected_without_changing_profile_or_sessions(): void
    {
        $admin = $this->user('admin');
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        $this->employee('employee', 'Other', 'other@example.test');
        $this->insertSession($target['user']->id, 'target-session');

        $this->actingAs($admin)->patchJson("/api/employees/{$target['employee_id']}", [
            'name' => 'Changed',
            'email' => 'other@example.test',
            'professional_role_id' => $this->professionalRole('asistent-medical', 'Asistent medical'),
            'qualification_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertDatabaseHas('users', ['id' => $target['user']->id, 'name' => 'Maria Popescu', 'email' => 'maria@example.test']);
        $this->assertDatabaseHas('sessions', ['id' => 'target-session']);
    }

    public function test_admin_password_reset_hashes_audits_and_revokes_all_target_sessions(): void
    {
        $admin = $this->user('admin');
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        $this->insertSession($target['user']->id, 'target-session-one');
        $this->insertSession($target['user']->id, 'target-session-two');
        $password = 'a sufficiently long passphrase';

        $this->actingAs($admin)->postJson("/api/employees/{$target['employee_id']}/password-reset", [
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertNoContent();

        $this->assertTrue(password_verify($password, (string) DB::table('users')->where('id', $target['user']->id)->value('password')));
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session-one']);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session-two']);
        $this->assertDatabaseHas('employee_account_events', [
            'employee_id' => $target['employee_id'],
            'actor_user_id' => $admin->id,
            'event_type' => 'password_reset',
        ]);
        $this->assertNotContains('password', DB::getSchemaBuilder()->getColumnListing('employee_account_events'));
    }

    public function test_non_admin_cannot_reset_password_and_password_policy_is_enforced(): void
    {
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        $payload = ['password' => 'short', 'password_confirmation' => 'short'];

        $this->actingAs($this->user('head_nurse'))->postJson("/api/employees/{$target['employee_id']}/password-reset", $payload)->assertForbidden();
        $this->actingAs($this->user('admin'))->postJson("/api/employees/{$target['employee_id']}/password-reset", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
    }

    public function test_admin_removal_preserves_employee_and_history_and_revokes_sessions(): void
    {
        $admin = $this->user('admin');
        $this->employee('head_nurse', 'Lead', 'lead@example.test');
        $this->employee('head_doctor', 'Doctor', 'doctor@example.test');
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        $this->insertSession($target['user']->id, 'target-session');

        $this->actingAs($admin)->deleteJson("/api/employees/{$target['employee_id']}")->assertNoContent();

        $this->assertDatabaseHas('employees', [
            'id' => $target['employee_id'],
            'user_id' => $target['user']->id,
            'removed_by_user_id' => $admin->id,
        ]);
        $this->assertNotNull(DB::table('employees')->where('id', $target['employee_id'])->value('removed_at'));
        $this->assertDatabaseHas('employee_account_events', [
            'employee_id' => $target['employee_id'],
            'actor_user_id' => $admin->id,
            'event_type' => 'removed',
        ]);
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session']);
        $this->actingAs($admin)->getJson('/api/employees')->assertOk()->assertJsonMissing(['email' => 'maria@example.test']);
        $this->getJson("/api/employees/{$target['employee_id']}")->assertNotFound();
    }

    public function test_removed_employee_cannot_sign_in(): void
    {
        $target = $this->employee('employee', 'Maria Popescu', 'maria@example.test');
        DB::table('employees')->where('id', $target['employee_id'])->update(['removed_at' => now()]);

        $this->postJson('/login', ['email' => 'maria@example.test', 'password' => 'test passphrase fixture'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email']);
    }

    public function test_last_active_head_nurse_and_head_doctor_cannot_be_removed_or_demoted(): void
    {
        $admin = $this->user('admin');
        $headNurse = $this->employee('head_nurse', 'Lead', 'lead@example.test');
        $headDoctor = $this->employee('head_doctor', 'Doctor', 'doctor@example.test');

        $this->actingAs($admin)->deleteJson("/api/employees/{$headNurse['employee_id']}")->assertConflict();
        $this->deleteJson("/api/employees/{$headDoctor['employee_id']}")->assertConflict();
        $this->patchJson("/api/employees/{$headNurse['employee_id']}", [
            'professional_role_id' => $this->professionalRole('asistent-medical', 'Asistent medical'),
            'qualification_ids' => [],
        ])->assertConflict();
        $this->assertDatabaseHas('employees', ['id' => $headNurse['employee_id'], 'removed_at' => null]);
        $this->assertDatabaseHas('employees', ['id' => $headDoctor['employee_id'], 'removed_at' => null]);
    }

    private function createPayload(string $professionalCode, string $email): array
    {
        return [
            'name' => 'New '.$professionalCode,
            'email' => $email,
            'professional_role_id' => $this->professionalRole($professionalCode, $professionalCode),
            'qualification_ids' => [],
            'password' => 'a sufficiently long passphrase',
            'password_confirmation' => 'a sufficiently long passphrase',
        ];
    }

    /** @return array{user: User, employee_id: int} */
    private function employee(string $role, string $name, string $email): array
    {
        $user = $this->user($role, $name, $email);
        $code = match ($role) {
            'head_doctor' => 'medic-sef',
            'head_nurse' => 'asistenta-sefa',
            default => 'asistent-medical',
        };
        $employeeId = DB::table('employees')->insertGetId([
            'user_id' => $user->id,
            'professional_role_id' => $this->professionalRole($code, $name),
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

    private function insertSession(int $userId, string $sessionId): void
    {
        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'AccountManagementTest',
            'payload' => 'test-session-payload',
            'last_activity' => now()->timestamp,
        ]);
    }
}
