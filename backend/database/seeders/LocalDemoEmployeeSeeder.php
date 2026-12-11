<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\ProfessionalRole;
use App\Models\Qualification;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class LocalDemoEmployeeSeeder extends Seeder
{
    private const EMPLOYEES = [
        ['name' => 'Adrian Ionescu', 'email' => 'adrian.ionescu@example.com', 'role' => 'medic-sef', 'qualifications' => [], 'contract_hours' => null],
        ['name' => 'Elena Dumitru', 'email' => 'elena.dumitru@example.com', 'role' => 'asistenta-sefa', 'qualifications' => [], 'contract_hours' => null],
        ['name' => 'Maria Popescu', 'email' => 'maria.popescu@example.com', 'role' => 'asistent-medical', 'qualifications' => ['head_nurse_substitute', 'registrar_substitute'], 'contract_hours' => null],
        ['name' => 'Ana Marin', 'email' => 'ana.marin@example.com', 'role' => 'asistent-medical', 'qualifications' => ['registrar_substitute'], 'contract_hours' => null],
        ['name' => 'Alina Radu', 'email' => 'alina.radu@example.com', 'role' => 'ingrijitor', 'qualifications' => [], 'contract_hours' => null],
        ['name' => 'Mihai Stan', 'email' => 'mihai.stan@example.com', 'role' => 'brancardier', 'qualifications' => [], 'contract_hours' => 40],
        ['name' => 'Ioana Pavel', 'email' => 'ioana.pavel@example.com', 'role' => 'registrator', 'qualifications' => [], 'contract_hours' => 40],
        ['name' => 'Raluca Matei', 'email' => 'raluca.matei@example.com', 'role' => 'infirmier', 'qualifications' => [], 'contract_hours' => null],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Demo employees can only be seeded in the local environment.');
        }

        $admin = User::query()->where('application_role', 'admin')->orderBy('id')->first();
        if (! $admin) {
            throw new RuntimeException('Create a local Admin account first with acceptance:provision-admin.');
        }

        $roleIds = ProfessionalRole::query()->pluck('id', 'code')->all();
        $qualificationIds = Qualification::query()->pluck('id', 'code')->all();

        DB::transaction(function () use ($admin, $roleIds, $qualificationIds): void {
            foreach (self::EMPLOYEES as $record) {
                $roleId = $roleIds[$record['role']] ?? throw new RuntimeException("Missing professional role: {$record['role']}");
                $user = User::query()->firstOrNew(['email' => $record['email']]);

                if (! $user->exists) {
                    $user->name = $record['name'];
                    $user->application_role = 'employee';
                    $user->password = Str::random(64);
                    $user->save();
                } elseif ($user->application_role !== 'employee') {
                    throw new RuntimeException("Demo email is already used by a non-employee account: {$record['email']}");
                }

                $employee = Employee::query()->firstOrNew(['user_id' => $user->id]);
                if (! $employee->exists) {
                    $employee->professional_role_id = $roleId;
                    $employee->save();
                } elseif ((int) $employee->professional_role_id !== (int) $roleId) {
                    throw new RuntimeException("Demo employee already has a different professional role: {$record['email']}");
                }

                foreach ($record['qualifications'] as $code) {
                    $qualificationId = $qualificationIds[$code] ?? throw new RuntimeException("Missing qualification: {$code}");
                    $employee->qualifications()->syncWithoutDetaching([
                        $qualificationId => ['assigned_by_user_id' => $admin->id, 'assigned_at' => now()],
                    ]);
                }

                if ($record['contract_hours'] !== null && ! $employee->contracts()->exists()) {
                    $employee->contracts()->create([
                        'weekly_hours' => $record['contract_hours'],
                        'effective_from' => today()->toDateString(),
                        'effective_to' => null,
                    ]);
                }
            }
        });
    }
}
