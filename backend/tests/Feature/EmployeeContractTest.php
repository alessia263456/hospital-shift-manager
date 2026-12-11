<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_adds_a_contract_period_without_overwriting_history(): void
    {
        $admin = $this->user('admin');
        $employeeId = $this->employee();
        $oldId = DB::table('employee_contracts')->insertGetId([
            'employee_id' => $employeeId,
            'weekly_hours' => 40,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);

        $response = $this->actingAs($admin)->postJson("/api/employees/{$employeeId}/contracts", [
            'weekly_hours' => 32,
            'effective_from' => '2026-07-01',
        ])->assertCreated();
        $contractId = DB::table('employee_contracts')
            ->where('employee_id', $employeeId)
            ->whereNull('effective_to')
            ->value('id');

        $response->assertExactJson([
            'data' => [
                'id' => $contractId,
                'weekly_hours' => '32.00',
                'effective_from' => '2026-07-01',
                'effective_to' => null,
            ],
        ]);

        $this->assertDatabaseHas('employee_contracts', [
            'id' => $oldId,
            'weekly_hours' => '40.00',
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-06-30',
        ]);
    }

    public function test_only_admin_can_create_or_change_contract_hours(): void
    {
        $employeeId = $this->employee();
        $this->postJson("/api/employees/{$employeeId}/contracts", [
            'weekly_hours' => 40,
            'effective_from' => '2026-01-01',
        ])->assertUnauthorized();

        foreach (['employee', 'head_nurse', 'head_doctor'] as $role) {
            $this->actingAs($this->user($role))->postJson("/api/employees/{$employeeId}/contracts", [
                'weekly_hours' => 40,
                'effective_from' => '2026-01-01',
            ])->assertForbidden();
        }
    }

    public function test_contract_validation_rejects_nonpositive_hours_invalid_dates_and_overlaps(): void
    {
        $admin = $this->user('admin');
        $employeeId = $this->employee();

        $this->actingAs($admin)->postJson("/api/employees/{$employeeId}/contracts", [
            'weekly_hours' => 0,
            'effective_from' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['weekly_hours']);

        $this->postJson("/api/employees/{$employeeId}/contracts", [
            'weekly_hours' => 40,
            'effective_from' => 'not-a-date',
        ])->assertUnprocessable()->assertJsonValidationErrors(['effective_from']);

        DB::table('employee_contracts')->insert([
            'employee_id' => $employeeId,
            'weekly_hours' => 40,
            'effective_from' => '2026-01-01',
            'effective_to' => null,
        ]);
        $this->postJson("/api/employees/{$employeeId}/contracts", [
            'weekly_hours' => 36,
            'effective_from' => '2026-01-01',
        ])->assertUnprocessable()->assertJsonValidationErrors(['effective_from']);
    }

    public function test_contract_response_contains_no_scheduling_or_payroll_calculation(): void
    {
        $admin = $this->user('admin');
        $employeeId = $this->employee();
        $response = $this->actingAs($admin)->postJson("/api/employees/{$employeeId}/contracts", [
            'weekly_hours' => 40,
            'effective_from' => '2026-01-01',
        ])->assertCreated();

        $this->assertSame(['id', 'weekly_hours', 'effective_from', 'effective_to'], array_keys($response->json('data')));
    }

    private function employee(): int
    {
        $user = $this->user('employee', 'Contract employee', 'contract-employee@example.test');
        $roleId = DB::table('professional_roles')->insertGetId(['code' => 'assistant', 'name' => 'Asistent medical']);

        return DB::table('employees')->insertGetId(['user_id' => $user->id, 'professional_role_id' => $roleId]);
    }

    private function user(string $role, string $name = 'Staff test', ?string $email = null): User
    {
        $user = User::factory()->make(['name' => $name, 'email' => $email ?? fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
