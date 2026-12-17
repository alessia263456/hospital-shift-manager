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

    public function test_roster_read_requires_a_head_nurse_and_valid_month(): void
    {
        $this->getJson('/api/rosters?month=2027-01')->assertUnauthorized();

        foreach (['employee', 'head_doctor', 'admin'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/rosters?month=2027-01')->assertForbidden();
        }

        $this->actingAs($this->user('head_nurse'))
            ->getJson('/api/rosters?month=2027-13')->assertUnprocessable();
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
                'schema_version' => 1,
                'input_fingerprint' => $payload['input_fingerprint'],
                'status' => 'OPTIMAL',
                'optimality_proven' => true,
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
                        if (empty($place['replaced_by_place_id']) && in_array('asistent-medical', $place['eligible_role_codes'], true)) {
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
                'schema_version' => 1,
                'input_fingerprint' => $payload['input_fingerprint'],
                'status' => 'OPTIMAL',
                'optimality_proven' => true,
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

        $corrected = $this->patchJson("/api/rosters/2027-01/assignments/{$assignment['place_id']}", [
            'employee_id' => $secondEmployee->id,
            'reason' => 'Corectare manuală verificată',
        ])->assertOk()->json('data.assignments');
        $correctedAssignment = collect($corrected)->firstWhere('place_id', $assignment['place_id']);
        $this->assertSame($secondEmployee->id, $correctedAssignment['employee_id']);
        $this->assertSame('manual', $correctedAssignment['source']);
        $this->assertDatabaseHas('roster_assignment_history', [
            'place_key' => $assignment['place_id'],
            'previous_employee_id' => $firstEmployee->id,
            'current_employee_id' => $secondEmployee->id,
            'reason' => 'Corectare manuală verificată',
        ]);

        $this->postJson('/api/rosters/generate', ['month' => '2027-01'])->assertOk();
        $regenerated = $this->getJson('/api/rosters?month=2027-01')->assertOk()->json('data.assignments');
        $this->assertSame($secondEmployee->id, collect($regenerated)->firstWhere('place_id', $assignment['place_id'])['employee_id']);
        $roster = $this->getJson('/api/rosters?month=2027-01')->json('data');
        $this->postJson('/api/rosters/publish', ['month' => '2027-01', 'confirmed_vacancies_fingerprint' => str_repeat('0', 64)])->assertStatus(409);
        $this->postJson('/api/rosters/publish', ['month' => '2027-01', 'confirmed_vacancies_fingerprint' => $roster['vacancies_fingerprint']])
            ->assertOk()->assertJsonPath('data.status', 'published');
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
            'optimality_proven' => true,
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
                'schema_version' => 1,
                'input_fingerprint' => $payload['input_fingerprint'],
                'status' => 'OPTIMAL',
                'optimality_proven' => true,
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
