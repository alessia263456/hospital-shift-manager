<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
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
