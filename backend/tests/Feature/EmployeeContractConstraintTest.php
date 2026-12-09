<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EmployeeContractConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_periods_cannot_overlap_or_have_more_than_one_current_row(): void
    {
        $employeeId = $this->createEmployee();

        DB::table('employee_contracts')->insert([
            'employee_id' => $employeeId,
            'weekly_hours' => 40,
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-01-31',
        ]);

        try {
            DB::transaction(fn () => DB::table('employee_contracts')->insert([
                'employee_id' => $employeeId,
                'weekly_hours' => 38,
                'effective_from' => '2026-01-31',
                'effective_to' => '2026-02-28',
            ]));
            $this->fail('Overlapping inclusive contract periods were accepted.');
        } catch (QueryException) {
            $this->assertSame(1, DB::table('employee_contracts')->count());
        }

        DB::table('employee_contracts')->insert([
            'employee_id' => $employeeId,
            'weekly_hours' => 40,
            'effective_from' => '2026-02-01',
            'effective_to' => null,
        ]);

        try {
            DB::transaction(fn () => DB::table('employee_contracts')->insert([
                'employee_id' => $employeeId,
                'weekly_hours' => 35,
                'effective_from' => '2026-03-01',
                'effective_to' => null,
            ]));
            $this->fail('A second current contract was accepted.');
        } catch (QueryException) {
            $this->assertSame(2, DB::table('employee_contracts')->count());
        }
    }

    public function test_contract_checks_reject_nonpositive_hours_and_inverted_dates(): void
    {
        $employeeId = $this->createEmployee();

        foreach ([
            ['weekly_hours' => 0, 'effective_from' => '2026-01-01', 'effective_to' => null],
            ['weekly_hours' => 40, 'effective_from' => '2026-02-01', 'effective_to' => '2026-01-31'],
        ] as $contract) {
            try {
                DB::transaction(fn () => DB::table('employee_contracts')->insert(['employee_id' => $employeeId] + $contract));
                $this->fail('An invalid employee contract was accepted.');
            } catch (QueryException) {
                $this->assertSame(0, DB::table('employee_contracts')->count());
            }
        }
    }

    private function createEmployee(): int
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Contract Test Employee',
            'email' => 'contract@example.test',
            'password' => 'test-hash',
            'application_role' => 'employee',
        ]);
        $professionalRoleId = DB::table('professional_roles')->insertGetId([
            'code' => 'assistant',
            'name' => 'Assistant',
        ]);

        return DB::table('employees')->insertGetId([
            'user_id' => $userId,
            'professional_role_id' => $professionalRoleId,
        ]);
    }
}
