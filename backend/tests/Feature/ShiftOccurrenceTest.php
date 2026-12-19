<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\RosterInput;
use App\Models\User;
use App\Services\AutomaticShiftOccurrenceCreator;
use App\Services\CalendarClassificationProvider;
use App\Services\RosterSnapshotBuilder;
use App\Services\UnavailableCalendarClassificationProvider;
use App\Services\WholeRosterValidator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShiftOccurrenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-12-13 12:00:00');
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = in_array(date('N', strtotime($date)), ['6', '7'], true) ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => [
                    'classification' => 'hospital_closure',
                    'underlying_day_class' => $dayClass,
                    'is_public_holiday' => false,
                    'public_holiday_name' => null,
                    'closure' => ['is_closed' => true],
                    'automatic_generation_allowed' => false,
                ]];
            }
        });
    }

    public function test_manual_normal_shift_can_be_created_during_a_closure_using_the_underlying_day_pattern(): void
    {
        $headNurse = $this->user('head_nurse');

        $response = $this->actingAs($headNurse)->postJson('/api/shifts', [
            'date' => '2026-12-14',
            'shift_code' => 'weekday_night',
        ])->assertCreated();

        $response->assertJsonPath('data.roster_date', '2026-12-14')
            ->assertJsonPath('data.shift_code', 'weekday_night')
            ->assertJsonPath('data.end_date', '2026-12-15')
            ->assertJsonPath('data.calendar.closure.is_closed', true);
    }

    public function test_automatic_month_creation_skips_closures_and_preserves_existing_manual_occurrences(): void
    {
        $headNurse = $this->user('head_nurse');
        $manualId = $this->actingAs($headNurse)->postJson('/api/shifts', [
            'date' => '2026-12-14',
            'shift_code' => 'weekday_night',
        ])->assertCreated()->json('data.id');

        $creator = app(AutomaticShiftOccurrenceCreator::class);
        $first = $creator->createMissingForMonth('2026-12');
        $second = $creator->createMissingForMonth('2026-12');

        $this->assertSame(0, $first);
        $this->assertSame(0, $second);
        $this->assertDatabaseHas('shift_occurrences', ['id' => $manualId, 'status' => 'draft']);
        $this->assertSame(1, DB::table('shift_occurrences')->whereDate('roster_date', '2026-12-14')->count());
    }

    public function test_automatic_month_creation_adds_only_missing_patterns_once(): void
    {
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = in_array(date('N', strtotime($date)), ['6', '7'], true) ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => ['automatic_generation_allowed' => $date !== '2026-12-14']];
            }
        });

        $creator = app(AutomaticShiftOccurrenceCreator::class);
        $created = $creator->createMissingForMonth('2026-12');
        $again = $creator->createMissingForMonth('2026-12');

        $this->assertGreaterThan(0, $created);
        $this->assertSame(0, $again);
        $this->assertDatabaseMissing('shift_occurrences', ['roster_date' => '2026-12-14']);
        $this->assertDatabaseHas('shift_occurrences', ['roster_date' => '2026-12-15']);
    }

    public function test_snapshot_builder_keeps_manual_closure_occurrences_and_discloses_missing_history(): void
    {
        $this->actingAs($this->user('head_nurse'))->postJson('/api/shifts', [
            'date' => '2026-12-14', 'shift_code' => 'weekday_night',
        ])->assertCreated();

        $snapshot = app(RosterSnapshotBuilder::class)->build('2026-12');

        $this->assertCount(1, $snapshot['occurrences']);
        $this->assertSame('2026-12-14', $snapshot['occurrences'][0]['roster_date']);
        $this->assertSame('unavailable', $snapshot['boundary_context']['before']['state']);
        $this->assertSame('unavailable', $snapshot['boundary_context']['after']['state']);
    }

    public function test_snapshot_calendar_covers_the_full_month_touched_by_a_cross_month_shift(): void
    {
        $headNurse = $this->user('head_nurse');
        $occurrenceId = $this->actingAs($headNurse)->postJson('/api/shifts', [
            'date' => '2027-01-31',
            'shift_code' => 'weekend_night',
        ])->assertCreated()->json('data.id');
        $employeeUser = $this->user('employee');
        $employee = Employee::query()->create([
            'user_id' => $employeeUser->id,
            'professional_role_id' => DB::table('professional_roles')->where('code', 'asistent-medical')->value('id'),
        ]);
        $placeId = DB::table('shift_occurrence_places')
            ->where('shift_occurrence_id', $occurrenceId)
            ->value('id');

        $snapshot = app(RosterSnapshotBuilder::class)->build('2027-01', [['place_id' => $placeId, 'employee_id' => $employee->id]]);
        $validation = app(WholeRosterValidator::class)->validate($snapshot);
        $monthlyCapFindings = array_values(array_filter($validation->hardViolations, fn ($finding) => $finding->code === 'hours.monthly_cap'));

        $this->assertSame([], $monthlyCapFindings, 'The February portion of the Jan 31 shift must be checked against February workdays, not a zero-day calendar.');
        $this->assertContains('2027-02-28', array_column($snapshot['calendar'], 'local_date'));
    }

    public function test_occurrence_and_solver_snapshot_apply_head_nurse_eligibility_to_exact_five_patterns(): void
    {
        $headNurse = $this->user('head_nurse');
        $patterns = [
            'S1' => ['2026-12-14', 'weekday_morning', ['asistent-medical']],
            'S2' => ['2026-12-14', 'weekday_afternoon', ['asistent-medical', 'asistenta-sefa']],
            'S3' => ['2026-12-14', 'weekday_night', ['asistent-medical', 'asistenta-sefa']],
            'D12' => ['2026-12-12', 'weekend_morning', ['asistent-medical', 'asistenta-sefa']],
            'N12' => ['2026-12-12', 'weekend_night', ['asistent-medical', 'asistenta-sefa']],
        ];
        foreach ($patterns as [$date, $code]) {
            $this->actingAs($headNurse)->postJson('/api/shifts', ['date' => $date, 'shift_code' => $code])->assertCreated();
        }

        $headNurseEmployee = $this->employeeWithRole('asistenta-sefa');
        $registrarEmployee = $this->employeeWithRole('registrator');
        $occurrences = collect($this->actingAs($headNurse)->getJson('/api/shifts?month=2026-12')->assertOk()->json('data'))->keyBy('shift_code');
        $snapshot = app(RosterSnapshotBuilder::class)->build('2026-12', createMissingOccurrences: false);
        $snapshotOccurrences = collect($snapshot['occurrences'])->keyBy('shift_code');

        foreach ($patterns as $label => [$date, $code, $expected]) {
            $assistantRequirement = collect($occurrences->get($code)['staffing_requirements'])->firstWhere('role_code', 'asistent-medical');
            $this->assertSame($expected, $assistantRequirement['eligible_role_codes'], $label.' occurrence API');
            $snapshotRequirement = collect($snapshotOccurrences->get($code)['staffing_requirements'])->firstWhere('role_code', 'asistent-medical');
            $this->assertSame($expected, $snapshotRequirement['eligible_role_codes'], $label.' solver snapshot');
        }

        $weekdayMorning = $snapshotOccurrences->get('weekday_morning');
        $headNurseRequirement = collect($weekdayMorning['staffing_requirements'])->firstWhere('role_code', 'asistenta-sefa');
        $registrarRequirement = collect($weekdayMorning['staffing_requirements'])->firstWhere('role_code', 'registrator');
        $this->assertSame((int) $headNurseEmployee->id, $headNurseRequirement['designated_employee_id']);
        $this->assertSame('asistent-medical', $headNurseRequirement['substitute_role_code']);
        $this->assertSame('head_nurse_substitute', $headNurseRequirement['substitute_qualification_code']);
        $this->assertSame((int) $registrarEmployee->id, $registrarRequirement['designated_employee_id']);
        $this->assertSame('asistent-medical', $registrarRequirement['substitute_role_code']);
        $this->assertSame('registrar_substitute', $registrarRequirement['substitute_qualification_code']);
    }

    public function test_snapshot_builder_normalizes_a_preserved_brancardier_concediu_fallback(): void
    {
        $this->actingAs($this->user('head_nurse'))->postJson('/api/shifts', [
            'date' => '2026-12-14', 'shift_code' => 'weekday_morning',
        ])->assertCreated();
        $occurrence = DB::table('shift_occurrences')->whereDate('roster_date', '2026-12-14')->first();
        $brancardierRole = DB::table('professional_roles')->where('code', 'brancardier')->first();
        $staffUser = $this->user('employee');
        $employee = Employee::query()->create(['user_id' => $staffUser->id, 'professional_role_id' => $brancardierRole->id]);
        RosterInput::query()->create(['employee_id' => $employee->id, 'roster_date' => '2026-12-14', 'mark' => 'C']);
        $sourcePlaceId = DB::table('shift_occurrence_places')
            ->join('professional_roles', 'professional_roles.id', '=', 'shift_occurrence_places.professional_role_id')
            ->where('shift_occurrence_id', $occurrence->id)->where('professional_roles.code', 'brancardier')->value('shift_occurrence_places.id');

        $snapshot = app(RosterSnapshotBuilder::class)->build('2026-12', [['place_id' => $sourcePlaceId, 'employee_id' => $employee->id]]);
        $places = collect($snapshot['occurrences'][0]['staffing_places'])->keyBy(fn (array $place): string => (string) $place['place_id']);
        $source = $places->get((string) $sourcePlaceId);
        $fallback = $places->get((string) $source['replaced_by_place_id']);

        $this->assertSame('brancardier_concediu', $fallback['fallback_kind']);
        $this->assertNotSame($source['requirement_id'], $fallback['requirement_id']);
        $this->assertContains('ingrijitor', $fallback['eligible_role_codes']);
        $this->assertSame('ingrijitor', DB::table('shift_staffing_requirements')
            ->join('professional_roles', 'professional_roles.id', '=', 'shift_staffing_requirements.professional_role_id')
            ->where('shift_staffing_requirements.id', $fallback['requirement_id'])->value('professional_roles.code'));
        $this->assertSame((int) $employee->id, $source['assigned_employee_id']);
        $this->assertSame([], $snapshot['preserved_assignments']);
        $this->assertSame([], app(WholeRosterValidator::class)->validate($snapshot)->hardViolations);
    }

    private function employeeWithRole(string $roleCode): Employee
    {
        return Employee::query()->create([
            'user_id' => $this->user('employee')->id,
            'professional_role_id' => DB::table('professional_roles')->where('code', $roleCode)->value('id'),
        ]);
    }

    public function test_snapshot_builder_marks_shared_care_places_eligible_for_both_roles(): void
    {
        $this->actingAs($this->user('head_nurse'))->postJson('/api/shifts', [
            'date' => '2026-12-14', 'shift_code' => 'weekday_morning',
        ])->assertCreated();

        $snapshot = app(RosterSnapshotBuilder::class)->build('2026-12');
        $occurrence = collect($snapshot['occurrences'])->firstWhere('roster_date', '2026-12-14');
        $sharedRoles = ['infirmier', 'ingrijitor'];
        $careRequirement = collect($occurrence['staffing_requirements'])->firstWhere('eligible_role_codes', $sharedRoles);

        $this->assertNotNull($careRequirement);
        $carePlaces = collect($occurrence['staffing_places'])
            ->where('requirement_id', $careRequirement['requirement_id']);
        $this->assertNotEmpty($carePlaces);
        $this->assertTrue($carePlaces->every(fn (array $place): bool => $place['eligible_role_codes'] === $sharedRoles));
    }

    public function test_duplicate_dated_shift_occurrence_is_rejected(): void
    {
        $headNurse = $this->user('head_nurse');
        $payload = ['date' => '2026-12-14', 'shift_code' => 'weekday_morning'];
        $this->actingAs($headNurse)->postJson('/api/shifts', $payload)->assertCreated();
        $this->postJson('/api/shifts', $payload)->assertStatus(409);
    }

    public function test_month_response_includes_calendar_metadata_from_the_provider(): void
    {
        $response = $this->actingAs($this->user('head_nurse'))->getJson('/api/shifts?month=2026-12')->assertOk();

        $response->assertJsonPath('data', [])
            ->assertJsonPath('meta.calendar.0.date', '2026-12-01')
            ->assertJsonPath('meta.calendar.0.underlying_day_class', 'weekday')
            ->assertJsonPath('meta.calendar.0.closure.is_closed', true);
    }

    public function test_patch_shift_cannot_bypass_configuration_with_custom_requirements(): void
    {
        $headNurse = $this->user('head_nurse');
        $occurrence = $this->actingAs($headNurse)->postJson('/api/shifts', ['date' => '2026-12-14', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data.id');

        $this->patchJson("/api/shifts/{$occurrence}", [
            'date' => '2026-12-15',
            'shift_code' => 'weekday_morning',
            'requirements' => [],
        ])->assertUnprocessable();
    }

    public function test_post_shift_rejects_custom_staffing_requirements(): void
    {
        $this->actingAs($this->user('head_nurse'))->postJson('/api/shifts', [
            'date' => '2026-12-14',
            'shift_code' => 'weekday_morning',
            'requirements' => [],
        ])->assertUnprocessable();
    }

    public function test_published_occurrences_cannot_be_edited(): void
    {
        $headNurse = $this->user('head_nurse');
        $id = $this->actingAs($headNurse)->postJson('/api/shifts', ['date' => '2026-12-14', 'shift_code' => 'weekday_morning'])->assertCreated()->json('data.id');
        DB::table('shift_occurrences')->where('id', $id)->update(['status' => 'published']);

        $this->patchJson("/api/shifts/{$id}", ['date' => '2026-12-15', 'shift_code' => 'weekday_morning'])->assertStatus(409);
    }

    public function test_occurrence_routes_fail_explicitly_when_calendar_classification_is_unavailable(): void
    {
        $this->app->bind(CalendarClassificationProvider::class, UnavailableCalendarClassificationProvider::class);

        $this->actingAs($this->user('head_nurse'))->getJson('/api/shifts?month=2026-12')->assertStatus(503);
    }

    private function user(string $role): User
    {
        $user = User::factory()->make(['email' => fake()->unique()->safeEmail()]);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
