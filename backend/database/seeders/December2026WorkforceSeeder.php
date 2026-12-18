<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\ProfessionalRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

final class December2026WorkforceSeeder
{
    /** @return array{created: int, reused: int, mapping: array<string, array{employee_id: int, professional_role_code: string}>} */
    public function seed(): array
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Roster workforce provisioning is restricted to the local development environment.');
        }

        $source = json_decode(File::get(database_path('seeders/data/december_2026_roster.json')), true, flags: JSON_THROW_ON_ERROR);
        $roleIds = ProfessionalRole::query()->pluck('id', 'code')->all();
        $mapping = [];
        $created = 0;
        $reused = 0;

        DB::transaction(function () use ($source, $roleIds, &$mapping, &$created, &$reused): void {
            foreach ($source['employees'] as $label => $_) {
                $role = match (true) {
                    $label === 'Asistent 1' => 'asistenta-sefa',
                    str_starts_with($label, 'Asistent ') => 'asistent-medical',
                    str_starts_with($label, 'Infirmier ') => 'infirmier',
                    str_starts_with($label, 'Îngrijitor ') => 'ingrijitor',
                    $label === 'Registrator' => 'registrator',
                    $label === 'Brancardier' => 'brancardier',
                    default => throw new RuntimeException("Unknown source roster label: {$label}"),
                };
                $roleId = $roleIds[$role] ?? throw new RuntimeException("Missing professional role: {$role}");
                $email = 'roster-source-'.Str::slug(Str::ascii($label)).'@example.test';
                $user = User::query()->where('email', $email)->first();

                if ($user === null) {
                    $user = new User([
                        'name' => $label,
                        'email' => $email,
                        'password' => Str::random(64),
                    ]);
                    $user->application_role = 'employee';
                    $user->save();
                    $employee = Employee::query()->create(['user_id' => $user->id, 'professional_role_id' => $roleId]);
                    $created++;
                } else {
                    if ($user->application_role !== 'employee' || $user->name !== $label) {
                        throw new RuntimeException("The source workforce email is owned by an unrelated account: {$email}");
                    }
                    $employee = Employee::query()->where('user_id', $user->id)->first();
                    if ($employee === null || (int) $employee->professional_role_id !== (int) $roleId) {
                        throw new RuntimeException("The existing source workforce record is incomplete or has a different role: {$label}");
                    }
                    $reused++;
                }

                $mapping[$label] = ['employee_id' => (int) $employee->id, 'professional_role_code' => $role];
            }
        });

        return ['created' => $created, 'reused' => $reused, 'mapping' => $mapping];
    }
}
