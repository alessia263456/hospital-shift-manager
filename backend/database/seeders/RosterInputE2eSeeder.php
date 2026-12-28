<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\ProfessionalRole;
use App\Models\ShiftDefinition;
use App\Models\ShiftOccurrence;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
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

        $headNurse = new User([
            'name' => 'Head Nurse E2E',
            'email' => 'head-nurse-e2e@example.test',
            'password' => Hash::make($password),
        ]);
        $headNurse->application_role = 'head_nurse';
        $headNurse->save();

        $year = (int) now()->format('Y');
        DB::table('holiday_calendar_years')->insertOrIgnore([
            ['year' => $year, 'refreshed_at' => now()],
            ['year' => $year + 1, 'refreshed_at' => now()],
        ]);

        $source = json_decode(File::get(database_path('seeders/data/december_2026_roster.json')), true, flags: JSON_THROW_ON_ERROR);
        $mapping = [];
        foreach ($source['employees'] as $label => $_) {
            $role = match (true) {
                $label === 'Asistent 1' => 'asistenta-sefa',
                str_starts_with($label, 'Asistent ') => 'asistent-medical',
                str_starts_with($label, 'Infirmier ') => 'infirmier',
                str_starts_with($label, 'Îngrijitor ') => 'ingrijitor',
                $label === 'Registrator' => 'registrator',
                $label === 'Brancardier' => 'brancardier',
            };
            if ($label === 'Asistent 1') {
                $sourceUser = $headNurse;
            } else {
                $sourceUser = new User([
                    'name' => $label,
                    'email' => 'roster-source-'.strtolower(str_replace([' ', 'Î', 'î'], ['-', 'i', 'i'], $label)).'@example.test',
                    'password' => Hash::make(in_array($label, ['Asistent 2', 'Asistent 3', 'Asistent 4'], true) ? $password : Str::random(64)),
                ]);
                $sourceUser->application_role = 'employee';
                $sourceUser->save();
            }
            $sourceEmployee = Employee::query()->create([
                'user_id' => $sourceUser->id,
                'professional_role_id' => ProfessionalRole::query()->where('code', $role)->value('id'),
            ]);
            $mapping[$label] = ['employee_id' => (int) $sourceEmployee->id, 'professional_role_code' => $role];
        }

        foreach (['Asistent 3' => 'head_nurse_substitute', 'Asistent 6' => 'registrar_substitute'] as $label => $qualificationCode) {
            DB::table('employee_qualifications')->insert([
                'employee_id' => $mapping[$label]['employee_id'],
                'qualification_id' => DB::table('qualifications')->where('code', $qualificationCode)->value('id'),
                'assigned_by_user_id' => $headNurse->id,
                'assigned_at' => now(),
            ]);
        }

        app(December2026RosterSeeder::class)->seed($mapping);
        foreach (['Asistent 2', 'Asistent 4'] as $label) {
            DB::table('employee_qualifications')->insert([
                'employee_id' => $mapping[$label]['employee_id'],
                'qualification_id' => DB::table('qualifications')->where('code', 'head_nurse_substitute')->value('id'),
                'assigned_by_user_id' => $headNurse->id,
                'assigned_at' => now(),
            ]);
        }
        $rosterId = DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('id');
        if ($rosterId !== null) {
            DB::table('monthly_rosters')->where('id', $rosterId)->update(['status' => 'published']);
            DB::table('shift_occurrences')->whereIn('id', DB::table('roster_assignments')->where('monthly_roster_id', $rosterId)->select('shift_occurrence_id'))->update(['status' => 'published']);
        }

        $this->seedReplacementRoster($mapping);
    }

    /** @param array<string, array{employee_id: int, professional_role_code: string}> $mapping */
    private function seedReplacementRoster(array $mapping): void
    {
        $definition = ShiftDefinition::query()->where('code', 'weekday_morning')->firstOrFail();
        $roster = MonthlyRoster::query()->create([
            'roster_month' => '2027-04-01',
            'status' => 'published',
            'version' => 1,
            'is_stale' => false,
            'vacancies' => [],
            'findings' => [],
        ]);
        $employeesByRole = Employee::query()->with('professionalRole')->whereHas('user', fn ($query) => $query->whereNotIn('email', [
            'roster-source-asistent-2@example.test', 'roster-source-asistent-4@example.test',
        ]))->get()->groupBy(fn (Employee $employee): string => (string) $employee->professionalRole->code);

        foreach (['2027-04-01', '2027-04-02'] as $date) {
            $version = $definition->versions()->whereDate('effective_from', '<=', $date)
                ->orderByDesc('effective_from')->orderByDesc('version_number')->firstOrFail();
            $occurrence = ShiftOccurrence::query()->create([
                'shift_definition_id' => $definition->id,
                'shift_definition_version_id' => $version->id,
                'roster_date' => $date,
                'status' => 'published',
            ]);
            $usedEmployees = [];
            foreach ($version->requirements()->with('professionalRole')->where('required_count', '>', 0)->get() as $requirement) {
                $roleCode = (string) $requirement->professionalRole->code;
                $employees = $employeesByRole->get($roleCode, collect())->values();
                if ($roleCode === 'asistent-medical') {
                    $employees = $employees->sortBy(fn (Employee $employee): int => (int) $employee->id === $mapping['Asistent 3']['employee_id'] ? 0 : (int) $employee->id + 1)->values();
                }
                for ($placeNumber = 1; $placeNumber <= (int) $requirement->required_count; $placeNumber++) {
                    $employee = $employees->first(fn (Employee $candidate): bool => ! in_array((int) $candidate->id, $usedEmployees, true));
                    if ($employee === null) {
                        throw new RuntimeException("The replacement E2E roster has no unused {$roleCode} employee for {$date}.");
                    }
                    $usedEmployees[] = (int) $employee->id;
                    $place = $occurrence->places()->create([
                        'professional_role_id' => $requirement->professional_role_id,
                        'place_number' => $placeNumber,
                        'shift_staffing_requirement_id' => $requirement->id,
                    ]);
                    $roster->assignments()->create([
                        'shift_occurrence_id' => $occurrence->id,
                        'place_key' => (string) $place->id,
                        'employee_id' => $employee->id,
                        'source' => 'generated',
                    ]);
                }
            }
        }
    }
}
