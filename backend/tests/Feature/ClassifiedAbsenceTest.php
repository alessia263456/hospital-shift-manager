<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\CalendarClassificationProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClassifiedAbsenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=']);
        $this->seed();
        $this->app->bind(CalendarClassificationProvider::class, fn () => new class implements CalendarClassificationProvider
        {
            public function forDate(string $date): array
            {
                $dayClass = Carbon::parse($date)->isWeekend() ? 'weekend_holiday' : 'weekday';

                return ['day_class' => $dayClass, 'metadata' => ['classification' => $dayClass, 'underlying_day_class' => $dayClass, 'is_public_holiday' => false, 'public_holiday_name' => null, 'closure' => ['is_closed' => false]]];
            }
        });
    }

    public function test_head_nurse_can_preview_and_create_cross_month_classified_absence_and_effective_vacancy(): void
    {
        [$employee, $assignment] = $this->publishedAssignment('2026-12-31');
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-31&end_date=2027-01-01')
            ->assertOk()->assertJsonCount(1, 'data.affected_assignments');

        $created = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $employee->id, 'classification' => 'CM', 'start_date' => '2026-12-31', 'end_date' => '2027-01-01',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated()->assertJsonPath('data.classification', 'CM')->assertJsonPath('data.days.0.date', '2026-12-31');

        $this->assertDatabaseHas('roster_assignments', ['id' => $assignment, 'employee_id' => null]);
        $this->assertDatabaseHas('classified_absence_assignments', ['roster_assignment_id' => $assignment, 'original_employee_id' => $employee->id, 'effective_employee_id' => null]);
        $this->actingAs($nurse)->getJson('/api/absences?month=2026-12')->assertOk()->assertJsonCount(1, 'data');
        $attendance = $this->actingAs($nurse)->getJson('/api/attendance?month=2026-12')->assertOk();
        $this->assertSame((int) $created->json('data.id'), $attendance->json('data.0.classified_absence.id'));
        $this->assertSame(1, $attendance->json('data.0.classified_absence.absence_version'));
        $this->assertSame(1, $attendance->json('data.0.classified_absence.day_version'));
        $this->assertNull($attendance->json('data.0.effective_assignment.employee_id'));
        $this->actingAs($nurse)->getJson('/api/rosters?month=2026-12')->assertOk()->assertJsonPath('data.classified_absences.0.classification', 'CM')->assertJsonPath('data.assignments.0.effective_employee_id', null);
        $this->actingAs($nurse)->putJson('/api/roster-inputs?month=2026-12', ['entries' => [['employee_id' => $employee->id, 'date' => '2026-12-31', 'mark' => 'C']]])->assertUnprocessable();
        $occurrenceId = DB::table('roster_assignments')->where('id', $assignment)->value('shift_occurrence_id');
        $revision = $this->actingAs($nurse)->postJson('/api/rosters/2026-12/revisions')->assertOk()->json('data.id');
        $this->actingAs($nurse)->postJson("/api/rosters/2026-12/revisions/{$revision}/assignments", ['occurrence_id' => $occurrenceId, 'employee_id' => $employee->id])->assertUnprocessable();
        $this->assertGreaterThan(0, $created->json('data.version'));
    }

    public function test_overlap_is_rejected_and_edit_cancel_keep_history_without_restoring_assignment(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-14&end_date=2026-12-14')->assertOk();
        $group = $this->actingAs($nurse)->postJson('/api/absences', ['employee_id' => $employee->id, 'classification' => 'CO', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14', 'preview_version' => $preview->json('data.preview_version')])->assertCreated();
        $newPreview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-14&end_date=2026-12-15')->assertOk();
        $overlap = $this->actingAs($nurse)->postJson('/api/absences', ['employee_id' => $employee->id, 'classification' => 'CM', 'start_date' => '2026-12-14', 'end_date' => '2026-12-15', 'preview_version' => $newPreview->json('data.preview_version')])->assertStatus(409);
        $this->actingAs($nurse)->postJson('/api/absences/'.$group->json('data.id').'/cancel', ['expected_version' => $group->json('data.version')])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('roster_assignments', ['id' => $assignment, 'employee_id' => null]);
        $this->assertDatabaseCount('classified_absence_history', 2);
        $this->assertNotNull($overlap->json('message'));
    }

    public function test_employee_without_linked_profile_cannot_read_classified_absences(): void
    {
        [$employee] = $this->publishedAssignment();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-14&end_date=2026-12-14')->assertOk();
        $absence = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $employee->id, 'classification' => 'CM', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated();

        $orphan = $this->user('employee');
        $this->actingAs($orphan)->getJson('/api/absences?month=2026-12')->assertForbidden();
        $this->actingAs($orphan)->getJson('/api/absences/'.$absence->json('data.id'))->assertForbidden();
    }

    public function test_classified_absence_cannot_be_completed_as_estimated_worked_attendance(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-14&end_date=2026-12-14')->assertOk();
        $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $employee->id, 'classification' => 'CM', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated();

        $this->actingAs($nurse)->postJson('/api/attendance/manual', [
            'assignment_id' => $assignment, 'clocked_in_at' => '2026-12-14T07:00:00+02:00',
            'clocked_out_at' => '2026-12-14T15:00:00+02:00', 'verified' => true,
        ])->assertUnprocessable();
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_legacy_absence_adopts_classified_ab_source_and_returns_compatible_shape(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $response = $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/absences', ['assignment_id' => $assignment])
            ->assertCreated()->assertJsonPath('data.assignment_id', $assignment)->assertJsonPath('data.classification', 'Ab.');
        $this->assertDatabaseHas('attendance_absences', ['roster_assignment_id' => $assignment, 'classified_absence_id' => $response->json('data.absence_id')]);
        $this->assertDatabaseHas('classified_absences', ['id' => $response->json('data.absence_id'), 'employee_id' => $employee->id]);
        $repeat = $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/absences', ['assignment_id' => $assignment])->assertCreated();
        $this->assertSame($response->json('data.id'), $repeat->json('data.id'));
        $this->assertSame($response->json('data.absence_id'), $repeat->json('data.absence_id'));
    }

    public function test_absence_reads_are_scoped_and_mutations_are_head_nurse_only(): void
    {
        [$employee] = $this->publishedAssignment();
        foreach (['employee', 'head_doctor', 'admin'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-14&end_date=2026-12-14')->assertForbidden();
            $this->actingAs($user)->postJson('/api/absences', [])->assertForbidden();
        }
        $this->actingAs($this->user('head_nurse'))->getJson('/api/absences?month=2026-12')->assertOk();
    }

    public function test_existing_legacy_row_is_linked_without_creating_a_second_legacy_record(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $row = DB::table('roster_assignments')->where('id', $assignment)->first();
        $legacyId = DB::table('attendance_absences')->insertGetId([
            'employee_id' => $employee->id, 'roster_assignment_id' => $assignment, 'monthly_roster_id' => $row->monthly_roster_id,
            'roster_version' => 3, 'shift_occurrence_id' => $row->shift_occurrence_id, 'place_key' => $row->place_key,
            'assignment_snapshot' => json_encode(['roster_date' => '2026-12-14']), 'reported_by_user_id' => $this->user('head_nurse')->id,
            'reported_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/absences', ['assignment_id' => $assignment])->assertCreated();
        $this->assertSame($legacyId, $response->json('data.id'));
        $this->assertDatabaseCount('attendance_absences', 1);
        $this->assertDatabaseHas('attendance_absences', ['id' => $legacyId, 'classified_absence_id' => $response->json('data.absence_id')]);
    }

    private function publishedAssignment(string $date = '2026-12-14'): array
    {
        $user = $this->user('employee');
        $employee = Employee::query()->create(['user_id' => $user->id, 'professional_role_id' => DB::table('professional_roles')->value('id')]);
        $definition = DB::table('shift_definitions')->first();
        $version = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->orderByDesc('version_number')->first();
        $occurrence = DB::table('shift_occurrences')->insertGetId(['shift_definition_id' => $definition->id, 'shift_definition_version_id' => $version->id, 'roster_date' => $date, 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        $roster = DB::table('monthly_rosters')->insertGetId(['roster_month' => substr($date, 0, 7).'-01', 'status' => 'published', 'version' => 3, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $assignment = DB::table('roster_assignments')->insertGetId(['monthly_roster_id' => $roster, 'shift_occurrence_id' => $occurrence, 'place_key' => 'classified-test-'.$date, 'employee_id' => $employee->id, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);

        return [$employee, $assignment];
    }

    private function user(string $role): User
    {
        static $sequence = 0;
        $sequence++;
        $user = new User(['name' => ucfirst($role), 'email' => "classified-{$role}-{$sequence}@example.test", 'password' => 'a-very-long-password-for-tests']);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
