<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\ProfessionalRole;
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
        $rosterId = DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('id');
        if ($rosterId !== null) {
            DB::table('monthly_rosters')->where('id', $rosterId)->update(['status' => 'published']);
            DB::table('shift_occurrences')->whereIn('id', DB::table('roster_assignments')->where('monthly_roster_id', $rosterId)->select('shift_occurrence_id'))->update(['status' => 'published']);
        }
    }
}
