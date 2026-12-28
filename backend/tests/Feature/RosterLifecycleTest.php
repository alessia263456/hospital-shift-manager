<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\RosterGenerationRun;
use App\Models\ShiftDefinition;
use App\Models\ShiftOccurrence;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
use App\Services\ShiftOccurrenceSynchronizer;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RosterLifecycleTest extends TestCase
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

    public function test_roster_read_exposes_published_employee_view_and_head_nurse_planning_view(): void
    {
        $this->getJson('/api/rosters?month=2027-01')->assertUnauthorized();

        $this->actingAs($this->user('employee'))->getJson('/api/rosters?month=2027-01')->assertOk()
            ->assertJsonPath('data.status', 'unpublished')
            ->assertJsonPath('data.assignments', []);

        $this->actingAs($this->user('admin'))->getJson('/api/rosters?month=2027-01')->assertForbidden();

        $this->actingAs($this->user('head_nurse'))
            ->getJson('/api/rosters?month=2027-13')->assertUnprocessable();
    }

    public function test_employee_roster_read_exposes_only_own_published_leave_and_day_off_marks(): void
    {
        $employee = $this->employee();
        $other = $this->employee();
        MonthlyRoster::query()->create(['roster_month' => '2027-01-01', 'status' => 'published', 'version' => 1, 'is_stale' => false]);
        DB::table('roster_inputs')->insert([
            ['employee_id' => $employee->id, 'roster_date' => '2027-01-04', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()],
            ['employee_id' => $employee->id, 'roster_date' => '2027-01-05', 'mark' => 'L', 'created_at' => now(), 'updated_at' => now()],
            ['employee_id' => $other->id, 'roster_date' => '2027-01-06', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($employee->user)->getJson('/api/rosters?month=2027-01')->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.personal_marks.0.date', '2027-01-04')
            ->assertJsonPath('data.personal_marks.0.mark', 'C')
            ->assertJsonPath('data.personal_marks.1.date', '2027-01-05')
            ->assertJsonPath('data.personal_marks.1.mark', 'L')
            ->assertJsonMissing(['employee_id' => $other->id]);

    }

    public function test_head_doctor_reads_only_published_department_assignments_without_planning_inputs_or_mutation_access(): void
    {
        $employee = $this->employee();
        $published = MonthlyRoster::query()->create(['roster_month' => '2027-01-01', 'status' => 'published', 'version' => 3, 'is_stale' => false]);
        $publishedPlace = $this->place('2027-01-04', 'weekday_morning');
        DB::table('shift_occurrences')->where('id', $publishedPlace->shift_occurrence_id)->update(['status' => 'published']);
        $published->assignments()->create([
            'shift_occurrence_id' => $publishedPlace->shift_occurrence_id,
            'place_key' => (string) $publishedPlace->id,
            'employee_id' => $employee->id,
            'source' => 'generated',
        ]);
        DB::table('roster_inputs')->insert([
            'employee_id' => $employee->id, 'roster_date' => '2027-01-04', 'mark' => 'PD', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->user('head_doctor'))->getJson('/api/rosters?month=2027-01')->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.version', 3)
            ->assertJsonCount(1, 'data.assignments')
            ->assertJsonPath('data.assignments.0.employee_id', $employee->id)
            ->assertJsonPath('data.assignments.0.employee_name', $employee->user->name)
            ->assertJsonMissingPath('data.personal_marks')
            ->assertJsonMissingPath('data.findings')
            ->assertJsonMissing(['mark' => 'PD']);

        $draft = MonthlyRoster::query()->create(['roster_month' => '2027-02-01', 'status' => 'draft', 'version' => 1, 'is_stale' => false]);
        $draftPlace = $this->place('2027-02-04', 'weekday_morning');
        $draft->assignments()->create([
            'shift_occurrence_id' => $draftPlace->shift_occurrence_id,
            'place_key' => (string) $draftPlace->id,
            'employee_id' => $employee->id,
            'source' => 'generated',
        ]);
        $this->actingAs($this->user('head_doctor'))->getJson('/api/rosters?month=2027-02')->assertOk()
            ->assertJsonPath('data.status', 'unpublished')
            ->assertJsonPath('data.assignments', []);

        $doctor = $this->user('head_doctor');
        $this->actingAs($doctor)->getJson('/api/shifts?month=2027-01')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $publishedPlace->shift_occurrence_id);
        $this->actingAs($doctor)->getJson('/api/shifts?month=2027-02')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($doctor)->postJson('/api/shifts', [
            'date' => '2027-02-05', 'shift_code' => 'weekday_morning',
        ])->assertForbidden();
        $this->actingAs($doctor)->patchJson('/api/shifts/'.$publishedPlace->shift_occurrence_id, [
            'date' => '2027-02-05', 'shift_code' => 'weekday_morning',
        ])->assertForbidden();

        $forbiddenMutations = [
            $this->postJson('/api/rosters/generate', ['month' => '2027-02']),
            $this->putJson('/api/rosters/2027-02/preparation', ['entries' => [], 'manual_assignments' => []]),
            $this->postJson('/api/rosters/2027-02/clear-generated'),
            $this->postJson('/api/rosters/2027-02/assignments', []),
            $this->postJson('/api/rosters/2027-02/undo'),
            $this->postJson('/api/rosters/2027-01/revisions'),
            $this->postJson('/api/rosters/2027-01/revisions/1/assignments', []),
            $this->postJson('/api/rosters/2027-01/revisions/1/undo'),
            $this->putJson('/api/rosters/2027-01/revisions/1/inputs', ['entries' => []]),
            $this->deleteJson('/api/rosters/2027-01/revisions/1'),
            $this->postJson('/api/rosters/2027-01/revisions/1/republish', []),
            $this->postJson('/api/rosters/2027-01/conflicts/preview', []),
            $this->postJson('/api/rosters/2027-01/conflicts/resolve', []),
            $this->patchJson('/api/rosters/2027-02/assignments/'.$draftPlace->id, []),
            $this->postJson('/api/rosters/publish', ['month' => '2027-02']),
        ];
        foreach ($forbiddenMutations as $response) {
            $response->assertForbidden();
        }
    }

    public function test_employee_roster_read_does_not_expose_planning_marks_for_unpublished_month(): void
    {
        $employee = $this->employee();
        DB::table('roster_inputs')->insert(['employee_id' => $employee->id, 'roster_date' => '2027-01-04', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($employee->user)->getJson('/api/rosters?month=2027-01')->assertOk()
            ->assertJsonPath('data.status', 'unpublished')
            ->assertJsonPath('data.personal_marks', []);
    }

    public function test_head_nurse_can_read_an_empty_month_roster(): void
    {
        $this->actingAs($this->user('head_nurse'))
            ->getJson('/api/rosters?month=2027-01')
            ->assertOk()
            ->assertJsonPath('data.month', '2027-01')
            ->assertJsonPath('data.status', 'empty');
    }

    public function test_generate_persists_validated_solver_result_and_provenance(): void
    {
        Http::fake(function ($request) {
            $payload = $request->data();
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id'])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response([
                'schema_version' => 5,
                'input_fingerprint' => $payload['input_fingerprint'],
                'status' => 'OPTIMAL',
                'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0],
                'context_complete' => false,
                'solver_identity' => 'python3.12.16+ortools9.15.6755',
                'elapsed_ms' => 1,
                'assignments' => [],
                'unfilled_places' => $vacancies,
            ]);
        });

        $response = $this->actingAs($this->user('head_nurse'))->postJson('/api/rosters/generate', ['month' => '2027-01']);
        $response->assertOk()->assertJsonPath('data.month', '2027-01')->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.provenance.solver_identity', 'python3.12.16+ortools9.15.6755')
            ->assertJsonPath('data.provenance.optimality_proven', true)
            ->assertJsonPath('data.context_complete', false);

        $this->assertDatabaseHas('monthly_rosters', ['roster_month' => '2027-01-01', 'status' => 'draft', 'is_stale' => false]);
        $this->assertDatabaseHas('roster_generation_runs', ['run_number' => 1, 'solver_status' => 'OPTIMAL', 'context_complete' => false]);
        $this->assertGreaterThan(0, $response->json('data.vacancies.0.place_id'));
        $this->assertSame('2027-01-01', $response->json('data.vacancies.0.date'));
        $this->assertSame('weekday_morning', $response->json('data.vacancies.0.shift_code'));
        $this->assertSame('asistenta-sefa', $response->json('data.vacancies.0.role_code'));
        $this->assertNotSame('', $response->json('data.vacancies.0.role_name'));

        $placeId = (string) $response->json('data.vacancies.0.place_id');
        MonthlyRoster::query()->whereDate('roster_month', '2027-01-01')->firstOrFail()->assignments()->where('place_key', $placeId)->delete();
        $this->getJson('/api/rosters?month=2027-01')->assertOk()
            ->assertJsonPath('data.vacancies.0.date', '2027-01-01')
            ->assertJsonPath('data.vacancies.0.shift_code', 'weekday_morning')
            ->assertJsonPath('data.vacancies.0.role_code', 'asistenta-sefa');
    }

    public function test_solver_failure_leaves_no_month_or_generation_run(): void
    {
        Http::fake(['*' => Http::response(['message' => 'unavailable'], 503)]);

        $this->actingAs($this->user('head_nurse'))->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertStatus(503);

        $this->assertDatabaseMissing('monthly_rosters', ['roster_month' => '2027-01-01']);
        $this->assertDatabaseCount('roster_generation_runs', 0);
    }

    public function test_manual_correction_survives_regeneration_and_publication_requires_current_shortage_confirmation(): void
    {
        $headNurse = $this->user('head_nurse');
        $firstEmployee = $this->employee();
        $secondEmployee = $this->employee();
        Http::fake(function ($request) {
            $payload = $request->data();
            $assignments = $payload['preserved_assignments'] ?? [];
            if ($assignments === []) {
                foreach ($payload['occurrences'] as $occurrence) {
                    foreach ($occurrence['staffing_places'] as $place) {
                        if (empty($place['replaced_by_place_id']) && ($place['role_code'] ?? null) === 'asistent-medical') {
                            $assignments[] = ['place_id' => $place['place_id'], 'employee_id' => $payload['employees'][0]['employee_id']];
                            break 2;
                        }
                    }
                }
            }
            $assignedPlaces = array_fill_keys(array_map(fn (array $assignment): string => (string) $assignment['place_id'], $assignments), true);
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    $placeId = (string) $place['place_id'];
                    if (empty($place['replaced_by_place_id']) && ! isset($assignedPlaces[$placeId])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response([
                'schema_version' => 5,
                'input_fingerprint' => $payload['input_fingerprint'],
                'status' => 'OPTIMAL',
                'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0],
                'context_complete' => false,
                'solver_identity' => 'python3.12.16+ortools9.15.6755',
                'elapsed_ms' => 1,
                'assignments' => $assignments,
                'unfilled_places' => $vacancies,
            ]);
        });

        $this->actingAs($headNurse)->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $assignments = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data.assignments');
        $assignment = collect($assignments)->first(fn (array $row): bool => $row['employee_id'] !== null);
        $this->assertNotNull($assignment);
        $this->assertSame($firstEmployee->id, $assignment['employee_id']);
        $initialHours = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data.monthly_scheduled_hours');
        $this->assertEquals(8, $initialHours[(string) $firstEmployee->id]);

        // Simulate a stale stored vacancy for a place that already has an employee.
        // Corrections must reconcile the roster response with validated assignments.
        $rosterModel = MonthlyRoster::query()->whereDate('roster_month', '2027-01-01')->firstOrFail();
        $rosterModel->vacancies = [['place_id' => $assignment['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.']];
        $rosterModel->save();

        $correctedResponse = $this->patchJson("/api/rosters/2027-01/assignments/{$assignment['place_id']}", [
            'employee_id' => $secondEmployee->id,
        ])->assertOk()->json('data');
        $this->assertNotContains($assignment['place_id'], array_column($correctedResponse['vacancies'], 'place_id'));
        $corrected = $correctedResponse['assignments'];
        $correctedAssignment = collect($corrected)->firstWhere('place_id', $assignment['place_id']);
        $this->assertSame($secondEmployee->id, $correctedAssignment['employee_id']);
        $this->assertSame('manual', $correctedAssignment['source']);
        $correctedHours = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data.monthly_scheduled_hours');
        $this->assertArrayNotHasKey((string) $firstEmployee->id, $correctedHours);
        $this->assertEquals(8, $correctedHours[(string) $secondEmployee->id]);
        $this->assertDatabaseHas('roster_assignment_history', [
            'place_key' => $assignment['place_id'],
            'previous_employee_id' => $firstEmployee->id,
            'current_employee_id' => $secondEmployee->id,
            'changed_by_user_id' => $headNurse->id,
            'source' => 'manual',
            'reason' => null,
        ]);

        $this->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $regenerated = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data.assignments');
        $this->assertSame($secondEmployee->id, collect($regenerated)->firstWhere('place_id', $assignment['place_id'])['employee_id']);
        $roster = $this->getJson('/api/rosters?month=2027-01')->json('data');
        $this->postJson('/api/rosters/publish', ['month' => '2027-01', 'confirmed_vacancies_fingerprint' => str_repeat('0', 64), 'confirmed_warnings_fingerprint' => str_repeat('0', 64)])->assertStatus(409);
        $this->postJson('/api/rosters/publish', ['month' => '2027-01', 'confirmed_vacancies_fingerprint' => $roster['vacancies_fingerprint'], 'confirmed_warnings_fingerprint' => $roster['warnings_fingerprint']])
            ->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_manual_exception_warnings_must_be_confirmed_and_are_audited_at_publication(): void
    {
        $headNurse = $this->user('head_nurse');
        $employee = $this->employee();
        Http::fake(function ($request) use ($employee) {
            $payload = $request->data();
            $assignments = [];
            $targetDates = ['2027-01-04', '2027-01-05', '2027-01-06', '2027-01-07', '2027-01-08'];
            foreach ($targetDates as $date) {
                foreach ($payload['occurrences'] as $occurrence) {
                    if ($occurrence['roster_date'] !== $date || $occurrence['shift_period'] !== 'morning') {
                        continue;
                    }
                    foreach ($occurrence['staffing_places'] as $place) {
                        if (empty($place['replaced_by_place_id']) && ($place['role_code'] ?? null) === 'asistent-medical') {
                            $assignments[] = ['place_id' => $place['place_id'], 'employee_id' => $employee->id];
                            break 2;
                        }
                    }
                }
            }
            $assignedPlaces = array_fill_keys(array_column($assignments, 'place_id'), true);
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id']) && ! isset($assignedPlaces[$place['place_id']])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response([
                'schema_version' => 5, 'input_fingerprint' => $payload['input_fingerprint'], 'status' => 'OPTIMAL',
                'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0], 'context_complete' => false, 'solver_identity' => 'python3.12.16+ortools9.15.6755',
                'elapsed_ms' => 1, 'assignments' => $assignments, 'unfilled_places' => $vacancies,
            ]);
        });

        $this->actingAs($headNurse)->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $occurrences = $this->getJson('/api/shifts?month=2027-01')->assertOk()->json('data');
        $sixthDay = collect($occurrences)->first(fn (array $occurrence): bool => $occurrence['roster_date'] === '2027-01-09' && $occurrence['shift_code'] === 'weekend_morning');
        $this->assertNotNull($sixthDay);
        $roster = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $vacancy = collect($roster['assignments'])->first(fn (array $assignment): bool => $assignment['occurrence_id'] === $sixthDay['id'] && $assignment['employee_id'] === null);
        $this->assertNotNull($vacancy);

        $this->patchJson("/api/rosters/2027-01/assignments/{$vacancy['place_id']}", ['employee_id' => $employee->id])->assertOk();
        $corrected = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $warningCodes = array_column($corrected['findings']['warnings'], 'code');
        $this->assertContains('rest.after_five_days', $warningCodes);
        $this->assertContains('rest.consecutive_workdays', $warningCodes);
        $this->assertContains('hours.weekly_cap', $warningCodes);

        $this->postJson('/api/rosters/publish', [
            'month' => '2027-01', 'confirmed_vacancies_fingerprint' => $corrected['vacancies_fingerprint'],
            'confirmed_warnings_fingerprint' => str_repeat('0', 64),
        ])->assertStatus(409);
        $published = $this->postJson('/api/rosters/publish', [
            'month' => '2027-01', 'confirmed_vacancies_fingerprint' => $corrected['vacancies_fingerprint'],
            'confirmed_warnings_fingerprint' => $corrected['warnings_fingerprint'],
        ]);
        $this->assertSame(200, $published->status(), $published->getContent());
        $published->assertJsonPath('data.status', 'published')->assertJsonPath('data.findings.audit_events.0.type', 'scheduling_warnings_acknowledged');
    }

    public function test_qualified_head_nurse_substitute_covers_fourth_morning_place(): void
    {
        $headNurse = $this->user('head_nurse');
        $employees = collect(range(1, 4))->map(fn (): Employee => $this->employee());
        $designated = $this->employee();
        $designated->update(['professional_role_id' => DB::table('professional_roles')->where('code', 'asistenta-sefa')->value('id')]);
        DB::table('employee_qualifications')->insert([
            'employee_id' => $employees->last()->id,
            'qualification_id' => DB::table('qualifications')->where('code', 'head_nurse_substitute')->value('id'),
            'assigned_by_user_id' => $headNurse->id, 'assigned_at' => now(),
        ]);
        DB::table('roster_inputs')->insert(['employee_id' => $designated->id, 'roster_date' => '2027-01-04', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(function ($request) {
            $payload = $request->data();
            $assignments = collect($payload['preserved_assignments'])->map(fn (array $row): array => ['place_id' => $row['place_id'], 'employee_id' => $row['employee_id']])->all();
            $covered = array_column($assignments, 'place_id');
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id']) && ! in_array($place['place_id'], $covered)) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response(['schema_version' => 5, 'input_fingerprint' => $payload['input_fingerprint'], 'status' => 'OPTIMAL', 'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0], 'context_complete' => false, 'solver_identity' => 'python3.12.16+ortools9.15.6755', 'elapsed_ms' => 1, 'assignments' => $assignments, 'unfilled_places' => $vacancies]);
        });
        $this->actingAs($headNurse)->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $occurrence = collect($this->getJson('/api/shifts?month=2027-01')->assertOk()->json('data'))
            ->first(fn (array $row): bool => $row['roster_date'] === '2027-01-04' && $row['shift_code'] === 'weekday_morning');
        $this->assertNotNull($occurrence);
        $occurrenceId = (int) $occurrence['id'];

        foreach ($employees as $employee) {
            $response = $this->postJson('/api/rosters/2027-01/assignments', ['occurrence_id' => $occurrenceId, 'employee_id' => $employee->id]);
            $this->assertSame(200, $response->status(), 'Employee '.$employee->id.': '.$response->getContent());
        }
        $roster = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $sameShift = collect($roster['assignments'])->where('occurrence_id', $occurrenceId)->whereNotNull('employee_id');
        $this->assertCount(4, $sameShift);
        $this->assertSame(0, $sameShift->where('is_overage', true)->count());
        $this->assertNotContains('coverage.staffing_overage', array_column($roster['findings']['warnings'], 'code'));
        $this->assertEquals(8, $roster['monthly_scheduled_hours'][(string) $employees->last()->id]);

        $nursePlaces = collect($occurrence['staffing_requirements'])->whereIn('role_code', ['asistent-medical', 'asistenta-sefa'])->flatMap(fn ($requirement) => $requirement['places'])->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->assertEmpty(array_intersect($nursePlaces, array_column($roster['vacancies'], 'place_id')));
        $regenerated = $this->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk()->json('data');
        $this->assertNotContains('coverage.staffing_overage', array_column($regenerated['findings']['warnings'], 'code'));
        $this->assertEmpty(array_intersect($nursePlaces, array_column($regenerated['vacancies'], 'place_id')));
        $this->postJson('/api/rosters/publish', ['month' => '2027-01', 'confirmed_vacancies_fingerprint' => $regenerated['vacancies_fingerprint'], 'confirmed_warnings_fingerprint' => $regenerated['warnings_fingerprint']])->assertOk();
        $revision = $this->postJson('/api/rosters/2027-01/revisions', [])->assertOk()->json('data');
        $path = '/api/rosters/2027-01/revisions/'.$revision['id'].'/assignments';
        $this->postJson($path, ['occurrence_id' => $occurrenceId, 'employee_id' => null, 'remove_employee_id' => $employees->last()->id])->assertOk();
        $edited = $this->postJson($path, ['occurrence_id' => $occurrenceId, 'employee_id' => $employees->last()->id])->assertOk()->json('data');
        $this->assertNotContains('coverage.staffing_overage', array_column($edited['findings']['warnings'], 'code'));
        $this->assertEmpty(array_intersect($nursePlaces, array_column($edited['vacancies'], 'place_id')));
    }

    public function test_publication_requires_acknowledgement_when_following_month_conflict_arrives(): void
    {
        $headNurse = $this->user('head_nurse');
        $employee = $this->employee();
        Http::fake(function ($request) {
            $payload = $request->data();
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id'])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response(['schema_version' => 5, 'input_fingerprint' => $payload['input_fingerprint'], 'status' => 'OPTIMAL', 'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0], 'context_complete' => false, 'solver_identity' => 'python3.12.16+ortools9.15.6755', 'elapsed_ms' => 1, 'assignments' => [], 'unfilled_places' => $vacancies]);
        });
        $this->actingAs($headNurse)->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $night = collect($this->getJson('/api/shifts?month=2027-01')->assertOk()->json('data'))->first(fn (array $row): bool => $row['roster_date'] === '2027-01-31' && $row['shift_code'] === 'weekend_night');
        $draft = $this->postJson('/api/rosters/2027-01/assignments', ['occurrence_id' => $night['id'], 'employee_id' => $employee->id])->assertOk()->json('data');
        $this->assertFalse($draft['context_complete']);
        $followingPlace = $this->place('2027-02-01', 'weekday_morning');
        $following = MonthlyRoster::query()->create(['roster_month' => '2027-02-01', 'status' => 'published', 'version' => 1, 'is_stale' => false]);
        $followingAssignment = $following->assignments()->create(['shift_occurrence_id' => $followingPlace->shift_occurrence_id, 'place_key' => (string) $followingPlace->id, 'employee_id' => $employee->id, 'source' => 'generated']);
        $this->getJson('/api/rosters?month=2027-01')->assertOk()->assertJsonFragment(['code' => 'rest.minimum_interval']);
        $payload = ['month' => '2027-01', 'confirmed_vacancies_fingerprint' => $draft['vacancies_fingerprint'], 'confirmed_warnings_fingerprint' => $draft['warnings_fingerprint']];
        $this->postJson('/api/rosters/publish', $payload)->assertStatus(409);
        $this->assertDatabaseHas('monthly_rosters', ['roster_month' => '2027-01-01', 'status' => 'draft']);
        $current = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $this->assertContains('rest.minimum_interval', array_column($current['findings']['hard_violations'], 'code'));
        $this->postJson('/api/rosters/publish', [
            'month' => '2027-01',
            'confirmed_vacancies_fingerprint' => $current['vacancies_fingerprint'],
            'confirmed_warnings_fingerprint' => $current['warnings_fingerprint'],
        ])->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertDatabaseHas('roster_assignments', ['id' => $followingAssignment->id]);
        $revision = $this->postJson('/api/rosters/2027-01/revisions', [])->assertOk()->json('data');
        $this->assertContains('rest.minimum_interval', array_column($revision['findings']['hard_violations'], 'code'));
        $this->postJson('/api/rosters/2027-01/revisions/'.$revision['id'].'/republish', [
            'confirmed_vacancies_fingerprint' => $revision['vacancies_fingerprint'],
            'confirmed_warnings_fingerprint' => $revision['warnings_fingerprint'],
        ])->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_manual_draft_can_exceed_staffing_target_and_publication_requires_overage_acknowledgement(): void
    {
        $headNurse = $this->user('head_nurse');
        $employees = collect(range(1, 4))->map(fn (): Employee => $this->employee());
        Http::fake(function ($request) {
            $payload = $request->data();
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id'])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response(['schema_version' => 5, 'input_fingerprint' => $payload['input_fingerprint'], 'status' => 'OPTIMAL', 'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0], 'context_complete' => false, 'solver_identity' => 'python3.12.16+ortools9.15.6755', 'elapsed_ms' => 1, 'assignments' => [], 'unfilled_places' => $vacancies]);
        });
        $this->actingAs($headNurse)->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $occurrence = collect($this->getJson('/api/shifts?month=2027-01')->assertOk()->json('data'))
            ->first(fn (array $row): bool => $row['roster_date'] === '2027-01-04' && $row['shift_code'] === 'weekday_morning');
        $this->assertNotNull($occurrence);
        $occurrenceId = (int) $occurrence['id'];

        foreach ($employees as $employee) {
            $response = $this->postJson('/api/rosters/2027-01/assignments', ['occurrence_id' => $occurrenceId, 'employee_id' => $employee->id]);
            $this->assertSame(200, $response->status(), 'Employee '.$employee->id.': '.$response->getContent());
        }
        $roster = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $sameShift = collect($roster['assignments'])->where('occurrence_id', $occurrenceId)->whereNotNull('employee_id');
        $this->assertCount(4, $sameShift);
        $this->assertSame(1, $sameShift->where('is_overage', true)->count());
        $this->assertContains('coverage.staffing_overage', array_column($roster['findings']['warnings'], 'code'));
        $this->assertEquals(8, $roster['monthly_scheduled_hours'][(string) $employees->last()->id]);

        $this->postJson('/api/rosters/publish', [
            'month' => '2027-01', 'confirmed_vacancies_fingerprint' => $roster['vacancies_fingerprint'],
            'confirmed_warnings_fingerprint' => str_repeat('0', 64),
        ])->assertStatus(409);

        $configured = $sameShift->first(fn (array $assignment): bool => ! $assignment['is_overage']);
        $this->postJson('/api/rosters/2027-01/assignments', ['occurrence_id' => $occurrenceId, 'employee_id' => null, 'remove_employee_id' => $configured['employee_id']])->assertOk();
        $reconciled = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $reconciledShift = collect($reconciled['assignments'])->where('occurrence_id', $occurrenceId)->whereNotNull('employee_id');
        $this->assertCount(3, $reconciledShift);
        $this->assertCount(0, $reconciledShift->where('is_overage', true));
        $this->assertDatabaseHas('roster_assignment_history', ['monthly_roster_id' => DB::table('monthly_rosters')->whereDate('roster_month', '2027-01-01')->value('id'), 'reason' => 'Reconciliere atribuire manuală excedentară']);
        // A missing following month does not prevent publishing an acknowledged overage.
        $this->postJson('/api/rosters/2027-01/assignments', ['occurrence_id' => $occurrenceId, 'employee_id' => $configured['employee_id']])->assertOk();
        $roster = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $this->assertFalse($roster['context_complete']);
        $this->postJson('/api/rosters/publish', [
            'month' => '2027-01', 'confirmed_vacancies_fingerprint' => $roster['vacancies_fingerprint'],
            'confirmed_warnings_fingerprint' => $roster['warnings_fingerprint'],
        ])->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.findings.audit_events.0.type', 'scheduling_warnings_acknowledged');

        $revision = $this->postJson('/api/rosters/2027-01/revisions', [])->assertOk()->json('data');
        $path = '/api/rosters/2027-01/revisions/'.$revision['id'].'/republish';
        $this->postJson($path, ['confirmed_vacancies_fingerprint' => $revision['vacancies_fingerprint'], 'confirmed_warnings_fingerprint' => str_repeat('0', 64)])->assertStatus(409);
        $this->postJson($path, ['confirmed_vacancies_fingerprint' => $revision['vacancies_fingerprint'], 'confirmed_warnings_fingerprint' => $revision['warnings_fingerprint']])->assertOk()->assertJsonPath('data.findings.audit_events.1.type', 'scheduling_warnings_acknowledged');
    }

    public function test_preparation_atomically_saves_inputs_and_manual_shifts_and_generation_preserves_them(): void
    {
        $headNurse = $this->user('head_nurse');
        $employee = $this->employee();
        $otherEmployee = $this->employee();
        $this->actingAs($headNurse);
        $occurrence = $this->postJson('/api/shifts', ['date' => '2026-12-18', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data');

        $prepared = $this->putJson('/api/rosters/2026-12/preparation', [
            'entries' => [
                ['employee_id' => $employee->id, 'date' => '2026-12-18', 'mark' => 'PA'],
                ['employee_id' => $otherEmployee->id, 'date' => '2026-12-18', 'mark' => 'C'],
            ],
            'manual_assignments' => [['occurrence_id' => $occurrence['id'], 'employee_id' => $employee->id]],
        ]);
        $this->assertSame(200, $prepared->status(), $prepared->getContent());
        $prepared->assertJsonPath('data.roster.status', 'empty')->assertJsonPath('data.inputs.0.mark', 'PA');
        $manual = collect($prepared->json('data.roster.assignments'))->first(fn (array $row): bool => $row['employee_id'] === $employee->id);
        $this->assertNotNull($manual);
        $this->assertSame('manual', $manual['source']);
        $this->assertEquals(8, $prepared->json('data.roster.monthly_scheduled_hours.'.$employee->id));

        Http::fake(function ($request) {
            $payload = $request->data();
            $assignments = $payload['preserved_assignments'] ?? [];
            $jsonPayload = json_decode($request->body());
            $this->assertIsObject($jsonPayload->preserved_assignments[0]->weekly_exception_hours);
            $assignedPlaces = array_fill_keys(array_map(fn (array $row): string => (string) $row['place_id'], $assignments), true);
            $vacancies = [];
            foreach ($payload['occurrences'] as $row) {
                foreach ($row['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id']) && ! isset($assignedPlaces[(string) $place['place_id']])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response(['schema_version' => 5, 'input_fingerprint' => $payload['input_fingerprint'], 'status' => 'OPTIMAL', 'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0], 'context_complete' => false, 'solver_identity' => 'python3.12.16+ortools9.15.6755', 'elapsed_ms' => 1, 'assignments' => $assignments, 'unfilled_places' => $vacancies]);
        });
        $generated = $this->postJson('/api/rosters/generate', ['month' => '2026-12']);
        $this->assertSame(200, $generated->status(), $generated->getContent());
        $this->assertSame($employee->id, collect($generated->json('data.assignments'))->first(fn (array $row): bool => $row['place_id'] === $manual['place_id'])['employee_id']);
        $this->assertDatabaseHas('roster_inputs', ['employee_id' => $otherEmployee->id, 'roster_date' => '2026-12-18', 'mark' => 'C']);

        $this->postJson('/api/rosters/2026-12/clear-generated')->assertOk()->assertJsonPath('data.generation_result_cleared', true);
        $this->putJson('/api/rosters/2026-12/preparation', [
            'entries' => [
                ['employee_id' => $employee->id, 'date' => '2026-12-18', 'mark' => 'PA'],
                ['employee_id' => $otherEmployee->id, 'date' => '2026-12-18', 'mark' => 'C'],
            ],
            'manual_assignments' => [['occurrence_id' => $occurrence['id'], 'employee_id' => $employee->id]],
        ])->assertOk()->assertJsonPath('data.roster.generation_result_cleared', true);
        $this->assertDatabaseHas('roster_assignments', ['monthly_roster_id' => DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('id'), 'employee_id' => $employee->id, 'source' => 'manual']);
        $this->assertDatabaseHas('roster_inputs', ['employee_id' => $otherEmployee->id, 'roster_date' => '2026-12-18', 'mark' => 'C']);

        MonthlyRoster::query()->whereDate('roster_month', '2026-12-01')->update(['is_stale' => true]);
        $recovered = $this->postJson('/api/rosters/generate', ['month' => '2026-12'])->assertOk()->json('data');
        $this->assertFalse($recovered['stale']);
        $this->assertSame($employee->id, collect($recovered['assignments'])->firstWhere('place_id', $manual['place_id'])['employee_id']);
    }

    public function test_published_revision_is_isolated_undoable_and_republished_atomically(): void
    {
        $headNurse = $this->user('head_nurse');
        $employee = $this->employee();
        Http::fake(function ($request) {
            $payload = $request->data();
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id'])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response(['schema_version' => 5, 'input_fingerprint' => $payload['input_fingerprint'], 'status' => 'OPTIMAL', 'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0], 'context_complete' => false, 'solver_identity' => 'python3.12.16+ortools9.15.6755', 'elapsed_ms' => 1, 'assignments' => [], 'unfilled_places' => $vacancies]);
        });
        $this->actingAs($headNurse);
        $this->postJson('/api/rosters/generate', ['month' => '2026-12'])->assertOk();
        $draft = $this->getJson('/api/rosters?month=2026-12')->assertOk()->json('data');
        $this->postJson('/api/rosters/publish', ['month' => '2026-12', 'confirmed_vacancies_fingerprint' => $draft['vacancies_fingerprint'], 'confirmed_warnings_fingerprint' => $draft['warnings_fingerprint']])->assertOk();
        $published = $this->getJson('/api/rosters?month=2026-12')->assertOk()->json('data');
        $revision = $this->postJson('/api/rosters/2026-12/revisions', [])->assertOk()->json('data');
        $occurrence = collect($this->getJson('/api/shifts?month=2026-12')->assertOk()->json('data'))
            ->first(fn (array $row): bool => $row['roster_date'] === '2026-12-18' && $row['shift_code'] === 'weekday_morning');
        $assistantPlaceIds = collect($occurrence['staffing_requirements'])->firstWhere('role_code', 'asistent-medical')['places'];
        $assistantPlaceIds = array_map(fn (array $row): string => (string) $row['id'], $assistantPlaceIds);
        $place = collect($published['assignments'])->first(fn (array $row): bool => $row['occurrence_id'] === $occurrence['id'] && $row['employee_id'] === null && in_array($row['place_id'], $assistantPlaceIds, true));
        $this->assertNotNull($place);

        $edited = $this->postJson("/api/rosters/2026-12/revisions/{$revision['id']}/assignments", ['occurrence_id' => $occurrence['id'], 'employee_id' => $employee->id]);
        $this->assertSame(200, $edited->status(), $edited->getContent());
        $this->assertSame($employee->id, collect($edited->json('data.assignments'))->first(fn (array $row): bool => $row['place_key'] === $place['place_id'])['employee_id']);
        $this->getJson('/api/rosters?month=2026-12')->assertOk()->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.assignments.'.collect($published['assignments'])->search(fn (array $row): bool => $row['place_id'] === $place['place_id']).'.employee_id', null);
        $this->postJson("/api/rosters/2026-12/revisions/{$revision['id']}/undo", [])->assertOk();
        $editedAgain = $this->postJson("/api/rosters/2026-12/revisions/{$revision['id']}/assignments", ['occurrence_id' => $occurrence['id'], 'employee_id' => $employee->id])->assertOk()->json('data');
        $republished = $this->postJson("/api/rosters/2026-12/revisions/{$revision['id']}/republish", ['confirmed_vacancies_fingerprint' => $editedAgain['vacancies_fingerprint'], 'confirmed_warnings_fingerprint' => $editedAgain['warnings_fingerprint']]);
        $this->assertSame(200, $republished->status(), $republished->getContent());
        $republished->assertJsonPath('data.status', 'published');
        $this->assertSame($employee->id, collect($republished->json('data.assignments'))->first(fn (array $row): bool => $row['place_id'] === $place['place_id'])['employee_id']);
        $headNurseRoster = $this->getJson('/api/rosters?month=2026-12')->assertOk()->json('data');
        $namedAssignment = collect($headNurseRoster['assignments'])->first(fn (array $row): bool => $row['employee_id'] === $employee->id);
        $this->assertSame($employee->user->name, $namedAssignment['employee_name']);
        $this->assertSame('Asistent medical', $namedAssignment['professional_role']);
        $this->assertDatabaseMissing('roster_revisions', ['id' => $revision['id']]);
    }

    public function test_manual_correction_replaces_a_hard_planning_mark_only_after_availability_confirmation(): void
    {
        $headNurse = $this->user('head_nurse');
        $employee = $this->employee();
        Http::fake(function ($request) {
            $payload = $request->data();
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    if (empty($place['replaced_by_place_id'])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response([
                'schema_version' => 5, 'input_fingerprint' => $payload['input_fingerprint'], 'status' => 'OPTIMAL',
                'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0], 'context_complete' => false, 'solver_identity' => 'python3.12.16+ortools9.15.6755',
                'elapsed_ms' => 1, 'assignments' => [], 'unfilled_places' => $vacancies,
            ]);
        });
        $this->actingAs($headNurse)->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        DB::table('roster_inputs')->insert(['employee_id' => $employee->id, 'roster_date' => '2027-01-04', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()]);
        $occurrences = $this->getJson('/api/shifts?month=2027-01')->assertOk()->json('data');
        $morning = collect($occurrences)->first(fn (array $occurrence): bool => $occurrence['roster_date'] === '2027-01-04' && $occurrence['shift_code'] === 'weekday_morning');
        $this->assertNotNull($morning);
        $roster = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data');
        $eligiblePlaceIds = collect($morning['staffing_requirements'])
            ->filter(fn (array $requirement): bool => $requirement['role_code'] === 'asistent-medical')
            ->flatMap(fn (array $requirement): array => array_column($requirement['places'], 'id'))->all();
        $vacancy = collect($roster['assignments'])->first(fn (array $assignment): bool => $assignment['occurrence_id'] === $morning['id'] && $assignment['employee_id'] === null && in_array($assignment['place_id'], array_map('strval', $eligiblePlaceIds), true));
        $this->assertNotNull($vacancy);

        $this->patchJson("/api/rosters/2027-01/assignments/{$vacancy['place_id']}", ['employee_id' => $employee->id])->assertUnprocessable();
        $this->assertDatabaseHas('roster_inputs', ['employee_id' => $employee->id, 'roster_date' => '2027-01-04', 'mark' => 'C']);
        $corrected = $this->patchJson("/api/rosters/2027-01/assignments/{$vacancy['place_id']}", ['employee_id' => $employee->id, 'confirm_availability' => true]);
        $this->assertSame(200, $corrected->status(), $corrected->getContent());
        $this->assertDatabaseMissing('roster_inputs', ['employee_id' => $employee->id, 'roster_date' => '2027-01-04']);
        $this->getJson('/api/rosters?month=2027-01')->assertOk()->assertJsonPath('data.findings.audit_events.0.type', 'planning_mark_replaced');
    }

    public function test_write_cutoff_closes_at_the_following_month_boundary(): void
    {
        $this->actingAs($this->user('head_nurse'));
        Carbon::setTestNow('2027-01-31 23:59:59 Europe/Bucharest');
        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => []])->assertOk();

        Carbon::setTestNow('2027-02-01 00:00:00 Europe/Bucharest');
        $this->putJson('/api/roster-inputs?month=2027-01', ['entries' => []])->assertStatus(409);
        $this->getJson('/api/rosters?month=2027-01')->assertOk();
    }

    public function test_head_nurse_can_clear_only_generated_assignments_in_an_editable_month_and_keeps_december_context(): void
    {
        $headNurse = $this->user('head_nurse');
        $firstEmployee = $this->employee();
        $secondEmployee = $this->employee();
        Carbon::setTestNow('2027-01-02 08:00:00 Europe/Bucharest');

        $december = MonthlyRoster::query()->create([
            'roster_month' => '2026-12-01', 'status' => 'draft', 'version' => 3,
            'is_stale' => false, 'vacancies' => [], 'findings' => [],
        ]);
        $january = MonthlyRoster::query()->create([
            'roster_month' => '2027-01-01', 'status' => 'draft', 'version' => 4,
            'is_stale' => false, 'vacancies' => [], 'findings' => [],
        ]);
        RosterGenerationRun::query()->create([
            'monthly_roster_id' => $january->id,
            'run_number' => 1,
            'input_fingerprint' => str_repeat('a', 64),
            'solver_identity' => 'test-solver',
            'solver_status' => 'OPTIMAL',
            'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0],
            'context_complete' => true,
            'elapsed_ms' => 1,
            'vacancies' => [],
            'findings' => [],
            'provenance' => ['run_number' => 1],
            'created_at' => now(),
        ]);
        $startedPlace = $this->place('2027-01-01', 'weekday_morning');
        $futurePlace = $this->place('2027-01-10', 'weekday_morning');
        $manualPlace = $this->place('2027-01-11', 'weekday_morning');
        $decemberPlace = $this->place('2026-12-31', 'weekday_morning');
        $started = $january->assignments()->create([
            'shift_occurrence_id' => $startedPlace->shift_occurrence_id,
            'place_key' => (string) $startedPlace->id,
            'employee_id' => $firstEmployee->id,
            'source' => 'generated',
        ]);
        $future = $january->assignments()->create([
            'shift_occurrence_id' => $futurePlace->shift_occurrence_id,
            'place_key' => (string) $futurePlace->id,
            'employee_id' => $firstEmployee->id,
            'source' => 'generated',
        ]);
        $manual = $january->assignments()->create([
            'shift_occurrence_id' => $manualPlace->shift_occurrence_id,
            'place_key' => (string) $manualPlace->id,
            'employee_id' => $secondEmployee->id,
            'source' => 'manual',
        ]);
        $imported = $december->assignments()->create([
            'shift_occurrence_id' => $decemberPlace->shift_occurrence_id,
            'place_key' => (string) $decemberPlace->id,
            'employee_id' => $firstEmployee->id,
            'source' => 'imported',
        ]);
        DB::table('roster_inputs')->insert([
            'employee_id' => $firstEmployee->id,
            'roster_date' => '2027-01-03',
            'mark' => 'C',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $requirementCount = DB::table('shift_occurrence_places')->where('shift_occurrence_id', $futurePlace->shift_occurrence_id)->count();

        $this->actingAs($this->user('employee'))->postJson('/api/rosters/2027-01/clear-generated')->assertForbidden();
        $this->actingAs($headNurse)->postJson('/api/rosters/2027-01/clear-generated')->assertOk()
            ->assertJsonPath('data.version', 5)
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseHas('roster_assignments', ['id' => $started->id, 'employee_id' => $firstEmployee->id, 'source' => 'generated']);
        $this->assertDatabaseHas('roster_assignments', ['id' => $manual->id, 'employee_id' => $secondEmployee->id, 'source' => 'manual']);
        $this->assertDatabaseHas('roster_assignments', ['id' => $imported->id, 'employee_id' => $firstEmployee->id, 'source' => 'imported']);
        $this->assertDatabaseHas('roster_assignments', ['id' => $future->id, 'employee_id' => null, 'source' => 'generated']);
        $this->assertDatabaseHas('roster_assignment_history', [
            'monthly_roster_id' => $january->id,
            'place_key' => (string) $futurePlace->id,
            'previous_employee_id' => $firstEmployee->id,
            'current_employee_id' => null,
            'changed_by_user_id' => $headNurse->id,
            'source' => 'generated',
        ]);
        $this->assertSame($requirementCount, DB::table('shift_occurrence_places')->where('shift_occurrence_id', $futurePlace->shift_occurrence_id)->count());
        $this->assertDatabaseHas('roster_inputs', ['employee_id' => $firstEmployee->id, 'roster_date' => '2027-01-03', 'mark' => 'C']);
        $this->assertSame(3, (int) DB::table('monthly_rosters')->whereDate('roster_month', '2026-12-01')->value('version'));
        $this->assertSame('2026-12-01', $imported->fresh()->roster->roster_month->toDateString());

        $solverPayloads = [];
        Http::fake(function ($request) use (&$solverPayloads) {
            $payload = $request->data();
            $solverPayloads[] = $payload;
            $assignments = $payload['preserved_assignments'] ?? [];
            $assignedPlaces = array_fill_keys(array_map(fn (array $assignment): string => (string) $assignment['place_id'], $assignments), true);
            $vacancies = [];
            foreach ($payload['occurrences'] as $occurrence) {
                foreach ($occurrence['staffing_places'] as $place) {
                    $placeId = (string) $place['place_id'];
                    if (empty($place['replaced_by_place_id']) && ! isset($assignedPlaces[$placeId])) {
                        $vacancies[] = ['place_id' => $place['place_id'], 'finding_code' => 'coverage.place_unfilled', 'explanation' => 'Locul de personal nu este acoperit.'];
                    }
                }
            }

            return Http::response([
                'schema_version' => 5,
                'input_fingerprint' => $payload['input_fingerprint'],
                'status' => 'OPTIMAL',
                'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0],
                'context_complete' => false,
                'solver_identity' => 'python3.12.16+ortools9.15.6755',
                'elapsed_ms' => 1,
                'assignments' => $assignments,
                'unfilled_places' => $vacancies,
            ]);
        });
        $this->actingAs($headNurse)->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $boundaryAssignments = $solverPayloads[0]['boundary_context']['before']['assignments'];
        $this->assertSame('complete', $solverPayloads[0]['boundary_context']['before']['state']);
        $this->assertContains((string) $decemberPlace->id, array_map(fn (array $row): string => (string) $row['place_id'], $boundaryAssignments));
        $this->assertDatabaseHas('roster_assignments', ['id' => $imported->id, 'employee_id' => $firstEmployee->id, 'source' => 'imported']);

        Carbon::setTestNow('2027-02-01 00:00:00 Europe/Bucharest');
        $this->actingAs($headNurse)->postJson('/api/rosters/2027-01/clear-generated')->assertStatus(409);
    }

    private function place(string $date, string $definitionCode): object
    {
        $definition = ShiftDefinition::query()->where('code', $definitionCode)->firstOrFail();
        $version = $definition->versions()->orderByDesc('version_number')->firstOrFail();
        $occurrence = ShiftOccurrence::query()->create([
            'roster_date' => $date,
            'shift_definition_id' => $definition->id,
            'shift_definition_version_id' => $version->id,
            'status' => 'draft',
        ]);
        app(ShiftOccurrenceSynchronizer::class)->createPlaces($occurrence->load('version'));
        $roleId = DB::table('professional_roles')->where('code', 'asistent-medical')->value('id');

        return $occurrence->places()->where('professional_role_id', $roleId)->orderBy('place_number')->firstOrFail();
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }

    private function employee(): Employee
    {
        return Employee::query()->create([
            'user_id' => $this->user('employee')->id,
            'professional_role_id' => DB::table('professional_roles')->where('code', 'asistent-medical')->value('id'),
        ]);
    }
}
