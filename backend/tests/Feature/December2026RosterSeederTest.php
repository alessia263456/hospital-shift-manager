<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\RosterLifecycleService;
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
        $this->assertDatabaseCount('roster_assignments', 253);
        $this->assertDatabaseCount('roster_assignment_history', 253);
        $this->assertDatabaseCount('roster_inputs', 164);
        $this->assertDatabaseHas('roster_assignments', [
            'employee_id' => $mapping['Asistent 1']['employee_id'],
            'source' => 'imported',
            'source_label' => 'Asistent 1',
        ]);

        $roster = $this->actingAs($this->user('head_nurse'))->getJson('/api/rosters?month=2026-12')->assertOk();
        $this->assertSame('ROSTER.md', $roster->json('data.source_provenance.source'));
        $this->assertNotEmpty($roster->json('data.findings.hard_violations'));
        $this->assertSame('S1', $this->sourceData()['employees']['Asistent 1'][1]);
        $this->assertSame(253, $roster->json('data.source_provenance.source_assignment_count'));
        $this->assertSame(164, $roster->json('data.source_provenance.source_planning_input_count'));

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

    public function test_seed_maps_qualified_assistant_shifts_into_unavailable_designated_roles(): void
    {
        $mapping = $this->employeeMapping();
        $headNurse = $this->user('head_nurse');
        foreach ([
            'Asistent 3' => 'head_nurse_substitute',
            'Asistent 6' => 'registrar_substitute',
        ] as $label => $qualificationCode) {
            DB::table('employee_qualifications')->insert([
                'employee_id' => $mapping[$label]['employee_id'],
                'qualification_id' => DB::table('qualifications')->where('code', $qualificationCode)->value('id'),
                'assigned_by_user_id' => $headNurse->id,
                'assigned_at' => now(),
            ]);
        }

        $this->artisan('roster:seed-december-2026', ['mapping' => $this->writeMapping($mapping)])->assertExitCode(0);

        foreach ([
            ['2026-12-28', 'weekday_morning', 'Asistent 3', 'asistenta-sefa'],
            ['2026-12-22', 'weekday_morning', 'Asistent 6', 'registrator'],
        ] as [$date, $shiftCode, $label, $targetRole]) {
            $occurrenceId = DB::table('shift_occurrences as o')
                ->join('shift_definitions as d', 'd.id', '=', 'o.shift_definition_id')
                ->whereDate('o.roster_date', $date)->where('d.code', $shiftCode)->value('o.id');
            $placeId = DB::table('shift_occurrence_places as p')
                ->join('shift_staffing_requirements as r', 'r.id', '=', 'p.shift_staffing_requirement_id')
                ->join('professional_roles as role', 'role.id', '=', 'r.professional_role_id')
                ->where('p.shift_occurrence_id', $occurrenceId)->where('role.code', $targetRole)->value('p.id');
            $assignment = DB::table('roster_assignments')->where('shift_occurrence_id', $occurrenceId)->where('place_key', (string) $placeId)->first();
            $designatedLabel = $targetRole === 'asistenta-sefa' ? 'Asistent 1' : 'Registrator';
            $expectedMark = $this->sourceData()['employees'][$designatedLabel][(int) substr($date, -2) - 1];

            $this->assertNotNull($assignment, "{$label} should occupy the designated {$targetRole} place on {$date}.");
            $this->assertSame($mapping[$label]['employee_id'], (int) $assignment->employee_id);
            $this->assertDatabaseHas('roster_inputs', [
                'employee_id' => $mapping[$designatedLabel]['employee_id'],
                'roster_date' => $date,
                'mark' => $expectedMark,
            ]);

            $this->assertTrue(DB::table('roster_assignments as a')
                ->join('shift_occurrences as o', 'o.id', '=', 'a.shift_occurrence_id')
                ->join('shift_definitions as d', 'd.id', '=', 'o.shift_definition_id')
                ->where('a.employee_id', $mapping[$label]['employee_id'])
                ->whereDate('o.roster_date', $date)->where('d.code', $shiftCode)->exists(),
                'Substitution recognition must preserve the employee and source shift.');

            $findings = app(RosterLifecycleService::class)->read('2026-12')['findings']['hard_violations'];
            $this->assertFalse(collect($findings)->contains(fn (array $finding): bool => $finding['occurrence_id'] === (string) $occurrenceId
                && $finding['place_id'] === (string) $placeId
                && in_array($finding['code'], ['assignment.designated_employee_required', 'assignment.qualification_missing'], true)));
        }
    }

    public function test_existing_imported_substitute_assignments_are_recognized_without_rewriting_them(): void
    {
        $mapping = $this->employeeMapping();
        $this->artisan('roster:seed-december-2026', ['mapping' => $this->writeMapping($mapping)])->assertExitCode(0);

        foreach ([
            ['2026-12-28', 'weekday_morning', 'Asistent 3', 'Asistent 1', 'asistenta-sefa', 'head_nurse_substitute'],
            ['2026-12-22', 'weekday_morning', 'Asistent 6', 'Registrator', 'registrator', 'registrar_substitute'],
        ] as [$date, $shiftCode, $substituteLabel, $designatedLabel, $targetRole, $qualificationCode]) {
            $employeeId = $mapping[$substituteLabel]['employee_id'];
            $employeeShift = DB::table('roster_assignments as a')
                ->join('shift_occurrences as o', 'o.id', '=', 'a.shift_occurrence_id')
                ->join('shift_definitions as d', 'd.id', '=', 'o.shift_definition_id')
                ->where('a.employee_id', $employeeId)->whereDate('o.roster_date', $date)->where('d.code', $shiftCode)
                ->first(['a.place_key', 'o.id as occurrence_id']);
            $this->assertNotNull($employeeShift);
            $originalPlace = (string) $employeeShift->place_key;

            DB::table('employee_qualifications')->insert([
                'employee_id' => $employeeId,
                'qualification_id' => DB::table('qualifications')->where('code', $qualificationCode)->value('id'),
                'assigned_by_user_id' => $this->user('head_nurse')->id,
                'assigned_at' => now(),
            ]);

            $data = app(RosterLifecycleService::class)->read('2026-12');
            $designatedPlaceId = (string) DB::table('shift_occurrence_places as p')
                ->join('shift_staffing_requirements as r', 'r.id', '=', 'p.shift_staffing_requirement_id')
                ->join('professional_roles as role', 'role.id', '=', 'r.professional_role_id')
                ->where('p.shift_occurrence_id', $employeeShift->occurrence_id)->where('role.code', $targetRole)->value('p.id');

            $this->assertNotContains($designatedPlaceId, array_column($data['vacancies'], 'place_id'), "The existing qualified substitute should cover {$targetRole} on {$date}. Vacancies: ".json_encode(array_values(array_filter($data['vacancies'], fn (array $vacancy): bool => (string) $vacancy['occurrence_id'] === (string) $employeeShift->occurrence_id)), JSON_THROW_ON_ERROR));
            $this->assertDatabaseHas('roster_assignments', [
                'employee_id' => $employeeId,
                'shift_occurrence_id' => $employeeShift->occurrence_id,
                'place_key' => $originalPlace,
            ]);
            $this->assertTrue(collect($data['findings']['hard_violations'])->every(fn (array $finding): bool => ! (
                $finding['occurrence_id'] === (string) $employeeShift->occurrence_id
                && $finding['place_id'] === $designatedPlaceId
                && in_array($finding['code'], ['assignment.designated_employee_required', 'assignment.qualification_missing'], true)
            )));

            // Repeating an existing assignment must not migrate its stored place
            // or return a revision state that has never been saved.
            $this->actingAs($this->user('head_nurse'))->postJson('/api/rosters/2026-12/assignments', [
                'occurrence_id' => $employeeShift->occurrence_id, 'employee_id' => $employeeId,
            ])->assertOk()->assertJsonPath('data.version', $data['version']);
            $this->assertDatabaseHas('roster_assignments', [
                'employee_id' => $employeeId, 'shift_occurrence_id' => $employeeShift->occurrence_id, 'place_key' => $originalPlace,
            ]);
            DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->update(['status' => 'published']);
            $revision = $this->postJson('/api/rosters/2026-12/revisions', [])->assertOk()->json('data');
            $revisionPath = '/api/rosters/2026-12/revisions/'.$revision['id'];
            $duplicate = $this->postJson($revisionPath.'/assignments', [
                'occurrence_id' => $employeeShift->occurrence_id, 'employee_id' => $employeeId,
            ])->assertOk()->json('data');
            $this->assertSame($revision['assignments'], $duplicate['assignments']);
            $this->assertSame($duplicate['assignments'], $this->getJson($revisionPath)->assertOk()->json('data.assignments'));
            $this->deleteJson($revisionPath)->assertOk();
            DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->update(['status' => 'draft']);
        }
    }

    public function test_december_eleven_recognizes_same_date_head_nurse_substitution_and_head_nurse_night_coverage(): void
    {
        $mapping = $this->employeeMapping();
        $headNurse = $this->user('head_nurse');
        DB::table('employee_qualifications')->insert([
            'employee_id' => $mapping['Asistent 3']['employee_id'],
            'qualification_id' => DB::table('qualifications')->where('code', 'head_nurse_substitute')->value('id'),
            'assigned_by_user_id' => $headNurse->id,
            'assigned_at' => now(),
        ]);
        $this->artisan('roster:seed-december-2026', ['mapping' => $this->writeMapping($mapping)])->assertExitCode(0);

        $data = app(RosterLifecycleService::class)->read('2026-12');
        $morning = DB::table('shift_occurrences as o')->join('shift_definitions as d', 'd.id', '=', 'o.shift_definition_id')
            ->whereDate('o.roster_date', '2026-12-11')->where('d.code', 'weekday_morning')->value('o.id');
        $night = DB::table('shift_occurrences as o')->join('shift_definitions as d', 'd.id', '=', 'o.shift_definition_id')
            ->whereDate('o.roster_date', '2026-12-11')->where('d.code', 'weekday_night')->value('o.id');
        $headNursePlace = (string) DB::table('shift_occurrence_places as p')
            ->join('shift_staffing_requirements as r', 'r.id', '=', 'p.shift_staffing_requirement_id')
            ->join('professional_roles as role', 'role.id', '=', 'r.professional_role_id')
            ->where('p.shift_occurrence_id', $morning)->where('role.code', 'asistenta-sefa')->value('p.id');
        $nightNursePlace = (string) DB::table('shift_occurrence_places as p')
            ->join('shift_staffing_requirements as r', 'r.id', '=', 'p.shift_staffing_requirement_id')
            ->join('professional_roles as role', 'role.id', '=', 'r.professional_role_id')
            ->where('p.shift_occurrence_id', $night)->where('role.code', 'asistent-medical')->value('p.id');

        $this->assertNotContains($headNursePlace, array_column($data['vacancies'], 'place_id'), 'Asistent 3 should substitute for the Head Nurse on S1 when the Head Nurse is assigned to S3 on that date.');
        $this->assertFalse(collect($data['findings']['warnings'])->contains(fn (array $finding): bool => $finding['occurrence_id'] === (string) $morning && $finding['code'] === 'coverage.staffing_overage'));
        $this->assertFalse(collect($data['findings']['hard_violations'])->contains(fn (array $finding): bool => $finding['occurrence_id'] === (string) $morning && $finding['code'] === 'coverage.place_count_mismatch'));
        $this->assertNotContains($nightNursePlace, array_column($data['vacancies'], 'place_id'), 'The Head Nurse assigned on S3 must cover the regular assistant staffing place without an artificial vacancy.');
        $this->assertDatabaseHas('roster_assignments', [
            'shift_occurrence_id' => $night,
            'employee_id' => $mapping['Asistent 1']['employee_id'],
        ]);
    }

    public function test_existing_roster_read_ignores_only_unassigned_places_above_the_configured_shared_care_count(): void
    {
        $mapping = $this->employeeMapping();
        $this->artisan('roster:seed-december-2026', ['mapping' => $this->writeMapping($mapping)])->assertExitCode(0);

        $occurrenceId = DB::table('shift_occurrences as o')
            ->join('shift_definitions as d', 'd.id', '=', 'o.shift_definition_id')
            ->whereDate('o.roster_date', '2026-12-12')->where('d.code', 'weekend_morning')->value('o.id');
        $requirement = DB::table('shift_staffing_requirements as r')
            ->join('professional_roles as role', 'role.id', '=', 'r.professional_role_id')
            ->where('r.shift_definition_version_id', DB::table('shift_occurrences')->where('id', $occurrenceId)->value('shift_definition_version_id'))
            ->where('role.code', 'ingrijitor')->first(['r.id', 'r.professional_role_id', 'r.required_count']);
        $this->assertSame(1, (int) $requirement->required_count);
        $extra = DB::table('shift_occurrence_places')->insertGetId([
            'shift_occurrence_id' => $occurrenceId,
            'shift_staffing_requirement_id' => $requirement->id,
            'professional_role_id' => $requirement->professional_role_id,
            'place_number' => 2,
        ]);
        $rosterId = DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('id');
        DB::table('monthly_rosters')->where('id', $rosterId)->update(['vacancies' => json_encode([
            ['place_id' => (string) $extra, 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'],
        ], JSON_THROW_ON_ERROR)]);

        $data = app(RosterLifecycleService::class)->read('2026-12');

        $this->assertNotContains((string) $extra, array_column($data['vacancies'], 'place_id'));
        $configuredCarePlaceId = (string) DB::table('shift_occurrence_places')
            ->where('shift_occurrence_id', $occurrenceId)->where('shift_staffing_requirement_id', $requirement->id)
            ->where('id', '<>', $extra)->value('id');
        $this->assertDatabaseHas('roster_assignments', [
            'shift_occurrence_id' => $occurrenceId,
            'place_key' => $configuredCarePlaceId,
            'employee_id' => $mapping['Îngrijitor 2']['employee_id'],
        ]);
        $this->assertFalse(collect($data['findings']['hard_violations'])->contains(fn (array $finding): bool => $finding['code'] === 'coverage.place_count_mismatch' && $finding['occurrence_id'] === $occurrenceId));
    }

    public function test_replacing_source_with_a_changed_mark_requires_matching_previous_source(): void
    {
        $mapping = $this->employeeMapping();
        $mappingPath = $this->writeMapping($mapping);
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath])->assertExitCode(0);
        $previous = $this->sourceData();
        $previous['employees']['Îngrijitor 1'][29] = 'S1';
        $previous['source_fingerprint'] = str_repeat('8', 64);
        $roster = MonthlyRoster::query()->firstOrFail();
        $roster->update(['source_provenance' => array_replace($roster->source_provenance, ['source_fingerprint' => $previous['source_fingerprint']])]);
        DB::table('roster_inputs')->where('employee_id', $mapping['Îngrijitor 1']['employee_id'])->whereDate('roster_date', '2026-12-30')->delete();
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath, '--replace-imported-source' => true])->assertExitCode(1);
        $this->artisan('roster:seed-december-2026', ['mapping' => $mappingPath, '--replace-imported-source' => true, '--previous-source' => $this->writeMapping($previous)])->assertExitCode(0);
        $this->assertDatabaseHas('roster_inputs', ['employee_id' => $mapping['Îngrijitor 1']['employee_id'], 'roster_date' => '2026-12-30', 'mark' => 'L']);
        $this->assertDatabaseCount('roster_assignments', 253);
        $this->assertDatabaseCount('roster_inputs', 164);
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
                'source_assignment_count' => 253,
                'source_planning_input_count' => 164,
            ], JSON_THROW_ON_ERROR),
        ]);

        $this->artisan('roster:seed-december-2026', [
            'mapping' => $mappingPath,
            '--replace-imported-source' => true,
        ])->assertExitCode(0);

        $this->assertDatabaseCount('roster_assignments', 253);
        $this->assertDatabaseCount('roster_assignment_history', 253);
        $this->assertDatabaseCount('roster_inputs', 164);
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

        $this->assertDatabaseCount('roster_assignments', 253);
        $this->assertDatabaseCount('roster_assignment_history', 253);
        $this->assertDatabaseCount('roster_inputs', 164);
        $this->assertSame(253, DB::table('roster_assignments')->where('monthly_roster_id', $rosterId)->where('source', 'imported')->count());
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
