<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class December2026RosterSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-12-17 12:00:00');
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => [
                    'classification' => $dayClass,
                    'underlying_day_class' => $dayClass,
                    'is_public_holiday' => false,
                    'public_holiday_name' => null,
                    'closure' => ['is_closed' => false],
                    'automatic_generation_allowed' => true,
                ]];
            }
        });
    }

    public function test_seed_requires_an_explicit_complete_existing_employee_map_and_imports_exact_source_data(): void
    {
        $mapping = $this->employeeMapping();
        $mappingPath = $this->writeMapping($mapping);

        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(0);

        $this->assertDatabaseCount('monthly_rosters', 1);
        $this->assertDatabaseHas('monthly_rosters', [
            'roster_month' => '2026-12-01',
            'status' => 'draft',
        ]);
        $this->assertDatabaseCount('roster_assignments', 255);
        $this->assertDatabaseCount('roster_assignment_history', 255);
        $this->assertDatabaseCount('roster_inputs', 163);
        $this->assertDatabaseHas('roster_assignments', [
            'employee_id' => $mapping['Asistent 1']['employee_id'],
            'source' => 'imported',
            'source_label' => 'Asistent 1',
        ]);

        $roster = $this->actingAs($this->user('head_nurse'))->getJson('/api/rosters?month=2026-12')->assertOk();
        $this->assertSame('ROSTER.md', $roster->json('data.source_provenance.source'));
        $this->assertNotEmpty($roster->json('data.findings.hard_violations'));
        $this->assertSame('S1', $this->sourceData()['employees']['Asistent 1'][1]);
        $this->assertSame(255, $roster->json('data.source_provenance.source_assignment_count'));
        $this->assertSame(163, $roster->json('data.source_provenance.source_planning_input_count'));

        $rosterId = DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('id');
        $shiftDefinitions = ['S1' => 'weekday_morning', 'S2' => 'weekday_afternoon', 'S3' => 'weekday_night', 'D12' => 'weekend_morning', 'N12' => 'weekend_night'];
        foreach ($this->sourceData()['employees'] as $label => $codes) {
            foreach ($codes as $index => $code) {
                $date = '2026-12-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                if (isset($shiftDefinitions[$code])) {
                    $this->assertTrue(DB::table('roster_assignments as assignments')
                        ->join('shift_occurrences as occurrences', 'occurrences.id', '=', 'assignments.shift_occurrence_id')
                        ->join('shift_definitions as definitions', 'definitions.id', '=', 'occurrences.shift_definition_id')
                        ->where('assignments.monthly_roster_id', $rosterId)
                        ->where('assignments.employee_id', $mapping[$label]['employee_id'])
                        ->whereDate('occurrences.roster_date', $date)
                        ->where('definitions.code', $shiftDefinitions[$code])
                        ->exists(), "Missing imported {$label} {$code} assignment on {$date}.");
                } elseif (in_array($code, ['C', 'L', 'E'], true)) {
                    $this->assertDatabaseHas('roster_inputs', [
                        'employee_id' => $mapping[$label]['employee_id'],
                        'roster_date' => $date,
                        'mark' => $code,
                    ]);
                }
            }
        }
        $this->assertDatabaseHas('roster_inputs', [
            'employee_id' => $mapping['Asistent 2']['employee_id'],
            'roster_date' => '2026-12-09',
            'mark' => 'L',
        ]);
    }

    public function test_repeated_seed_does_not_duplicate_data_or_overwrite_a_manual_correction(): void
    {
        $mapping = $this->employeeMapping();
        $mappingPath = $this->writeMapping($mapping);
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(0);

        $manualAssignment = DB::table('roster_assignments')
            ->where('employee_id', $mapping['Asistent 1']['employee_id'])
            ->where('source', 'imported')
            ->first();
        $this->assertNotNull($manualAssignment);
        $correctedEmployeeId = $mapping['Asistent 10']['employee_id'];
        DB::table('roster_assignments')->where('id', $manualAssignment->id)->update([
            'employee_id' => $correctedEmployeeId,
            'source' => 'manual',
        ]);
        DB::table('roster_assignment_history')->insert([
            'monthly_roster_id' => $manualAssignment->monthly_roster_id,
            'shift_occurrence_id' => $manualAssignment->shift_occurrence_id,
            'place_key' => $manualAssignment->place_key,
            'previous_employee_id' => $mapping['Asistent 1']['employee_id'],
            'current_employee_id' => $correctedEmployeeId,
            'changed_by_user_id' => $this->user('head_nurse')->id,
            'source' => 'manual',
            'reason' => 'Corectare de test',
            'created_at' => now(),
        ]);

        $before = [
            'occurrences' => DB::table('shift_occurrences')->whereBetween('roster_date', ['2026-12-01', '2026-12-31'])->count(),
            'assignments' => DB::table('roster_assignments')->count(),
            'inputs' => DB::table('roster_inputs')->whereBetween('roster_date', ['2026-12-01', '2026-12-31'])->count(),
            'history' => DB::table('roster_assignment_history')->count(),
        ];

        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(0);

        $this->assertSame($before['occurrences'], DB::table('shift_occurrences')->whereBetween('roster_date', ['2026-12-01', '2026-12-31'])->count());
        $this->assertSame($before['assignments'], DB::table('roster_assignments')->count());
        $this->assertSame($before['inputs'], DB::table('roster_inputs')->whereBetween('roster_date', ['2026-12-01', '2026-12-31'])->count());
        $this->assertSame($before['history'], DB::table('roster_assignment_history')->count());
        $this->assertDatabaseHas('roster_assignments', [
            'id' => $manualAssignment->id,
            'employee_id' => $correctedEmployeeId,
            'source' => 'manual',
        ]);
    }

    public function test_explicit_imported_source_replacement_reconciles_to_the_current_roster_source(): void
    {
        $mapping = $this->employeeMapping();
        $mappingPath = $this->writeMapping($mapping);
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(0);

        $sourceAssignment = DB::table('roster_assignments as assignments')
            ->join('shift_occurrences as occurrences', 'occurrences.id', '=', 'assignments.shift_occurrence_id')
            ->join('shift_definitions as definitions', 'definitions.id', '=', 'occurrences.shift_definition_id')
            ->where('assignments.source', 'imported')->whereDate('occurrences.roster_date', '2026-12-19')
            ->where('definitions.code', 'weekend_morning')->first(['assignments.id', 'assignments.monthly_roster_id']);
        $this->assertNotNull($sourceAssignment);
        DB::table('roster_assignments')->where('id', $sourceAssignment->id)->update(['employee_id' => $mapping['Asistent 3']['employee_id']]);
        DB::table('monthly_rosters')->where('id', $sourceAssignment->monthly_roster_id)->update([
            'source_provenance' => json_encode([
                'source' => 'ROSTER.md',
                'imported_at' => '2026-12-17T10:00:00+00:00',
                'source_fingerprint' => str_repeat('8', 64),
                'mapping_fingerprint' => str_repeat('9', 64),
                'source_assignment_count' => 255,
                'source_planning_input_count' => 163,
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->artisan('roster:seed-december-2026', [
            'mapping' => $mappingPath,
            '--replace-imported-source' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('roster_assignments', 255);
        $this->assertDatabaseCount('roster_assignment_history', 255);
        $this->assertDatabaseCount('roster_inputs', 163);
        $this->assertDatabaseHas('roster_assignments', [
            'monthly_roster_id' => $sourceAssignment->monthly_roster_id,
            'employee_id' => $mapping['Asistent 4']['employee_id'],
            'source' => 'imported',
            'source_label' => 'Asistent 4',
        ]);
        $mappingForFingerprint = $mapping;
        ksort($mappingForFingerprint);
        $this->assertDatabaseHas('monthly_rosters', [
            'id' => $sourceAssignment->monthly_roster_id,
            'source_provenance->source_fingerprint' => $this->sourceData()['source_fingerprint'],
            'source_provenance->mapping_fingerprint' => hash('sha256', json_encode($mappingForFingerprint, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
        ]);
    }

    public function test_incomplete_mapping_fails_before_any_roster_write(): void
    {
        $mapping = $this->employeeMapping();
        unset($mapping['Asistent 1']);
        $mappingPath = $this->writeMapping($mapping);

        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(1);

        $this->assertDatabaseCount('employees', 18);
        $this->assertDatabaseCount('monthly_rosters', 0);
        $this->assertDatabaseCount('shift_occurrences', 0);
        $this->assertDatabaseCount('roster_inputs', 0);
        $this->assertDatabaseCount('roster_assignments', 0);
    }

    public function test_role_mismatch_and_duplicate_mapping_are_rejected_before_roster_writes(): void
    {
        $mapping = $this->employeeMapping();
        $mapping['Asistent 1']['professional_role_code'] = 'ingrijitor';
        $mappingPath = $this->writeMapping($mapping);
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(1);

        $mapping = $this->employeeMapping();
        $mapping['Asistent 2']['employee_id'] = $mapping['Asistent 1']['employee_id'];
        $mappingPath = $this->writeMapping($mapping);
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(1);

        $this->assertDatabaseCount('monthly_rosters', 0);
        $this->assertDatabaseCount('shift_occurrences', 0);
        $this->assertDatabaseCount('roster_inputs', 0);
        $this->assertDatabaseCount('roster_assignments', 0);
    }

    public function test_explicit_replacement_replaces_only_an_unpublished_generated_draft(): void
    {
        $mapping = $this->employeeMapping();
        $mappingPath = $this->writeMapping($mapping);
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(0);

        $rosterId = DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('id');
        DB::table('monthly_rosters')->where('id', $rosterId)->update(['source_provenance' => null]);
        DB::table('roster_assignments')->where('monthly_roster_id', $rosterId)->update(['source' => 'generated', 'source_label' => null]);
        DB::table('roster_assignment_history')->where('monthly_roster_id', $rosterId)->update(['source' => 'generated', 'source_label' => null]);
        DB::table('roster_inputs')->whereBetween('roster_date', ['2026-12-01', '2026-12-31'])->update(['mark' => 'PD']);
        DB::table('monthly_rosters')->where('id', $rosterId)->update(['version' => 7]);

        $this->artisan('roster:seed-december-2026', [
            'mapping' => $mappingPath,
            '--replace-generated-draft' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('roster_assignments', 255);
        $this->assertDatabaseCount('roster_assignment_history', 255);
        $this->assertDatabaseCount('roster_inputs', 163);
        $this->assertSame(255, DB::table('roster_assignments')->where('monthly_roster_id', $rosterId)->where('source', 'imported')->count());
        $this->assertSame(0, DB::table('roster_generation_runs')->where('monthly_roster_id', $rosterId)->count());
        $this->assertSame(7, DB::table('monthly_rosters')->where('id', $rosterId)->value('version'));
        $this->assertDatabaseHas('monthly_rosters', ['id' => $rosterId, 'source_provenance->source' => 'ROSTER.md']);
    }

    /** @return array<string, array{employee_id: int, professional_role_code: string}> */
    private function employeeMapping(): array
    {
        $source = $this->sourceData();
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
            $user = User::factory()->create(['application_role' => 'employee']);
            $employee = Employee::query()->create([
                'user_id' => $user->id,
                'professional_role_id' => DB::table('professional_roles')->where('code', $role)->value('id'),
            ]);
            $mapping[$label] = ['employee_id' => (int) $employee->id, 'professional_role_code' => $role];
        }

        return $mapping;
    }

    /** @param array<string, array{employee_id: int, professional_role_code: string}> $mapping */
    private function writeMapping(array $mapping): string
    {
        $path = tempnam(sys_get_temp_dir(), 'roster-map-');
        File::put($path, json_encode($mapping, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $path;
    }

    /** @return array{month: string, source: string, employees: array<string, array<int, string|null>>} */
    private function sourceData(): array
    {
        return json_decode(File::get(database_path('seeders/data/december_2026_roster.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
