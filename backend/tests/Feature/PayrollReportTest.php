<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2027-01-02 12:00:00 Europe/Bucharest');
    }

    public function test_report_routes_are_limited_to_head_nurse_and_head_doctor(): void
    {
        $this->getJson('/api/payroll-reports?month=2026-12')->assertUnauthorized();
        foreach (['employee', 'admin'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/payroll-reports?month=2026-12')->assertForbidden();
        }
        $this->actingAs($this->user('head_nurse'))->getJson('/api/payroll-reports?month=2026-12')->assertOk();
        $this->actingAs($this->user('head_doctor'))->getJson('/api/payroll-reports?month=2026-12')->assertOk();
    }

    public function test_submission_requires_month_end_and_resolved_ended_assignments(): void
    {
        $this->publishedAssignment();
        Carbon::setTestNow('2026-12-20 12:00:00 Europe/Bucharest');
        $nurse = $this->user('head_nurse');
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertUnprocessable();
        Carbon::setTestNow('2027-01-02 12:00:00 Europe/Bucharest');
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertUnprocessable();
    }

    public function test_returned_report_resubmits_as_immutable_version_then_approval_locks_attendance(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->createAttendance($employee->id, $assignment);
        $nurse = $this->user('head_nurse');
        $doctor = $this->user('head_doctor');
        $submitted = $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.current_version', 1);
        $versionOne = $submitted->json('data.versions.0');
        $this->actingAs($doctor)->postJson('/api/payroll-reports/return', ['month' => '2026-12', 'reason' => 'Corectați prezența turei.'])->assertOk()->assertJsonPath('data.status', 'returned');
        $this->actingAs($nurse)->patchJson('/api/attendance/1', ['verified' => true])->assertOk();
        $resubmitted = $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.current_version', 2);
        $this->assertSame($versionOne['snapshot'], $resubmitted->json('data.versions.0.snapshot'));
        $this->actingAs($doctor)->postJson('/api/payroll-reports/approve', ['month' => '2026-12'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($nurse)->patchJson('/api/attendance/1', ['verified' => false])->assertStatus(409);
        $this->assertDatabaseCount('pontaj_report_versions', 2);
    }

    public function test_submitted_report_locks_classified_absence_create(): void
    {
        [$employee] = $this->publishedAssignment();
        $this->createAttendance($employee->id, (int) DB::table('roster_assignments')->value('id'));
        $nurse = $this->user('head_nurse');
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated();
        $preview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-14&end_date=2026-12-14')->assertOk();
        $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $employee->id, 'classification' => 'CO', 'start_date' => '2026-12-14', 'end_date' => '2026-12-14',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertStatus(409);
    }

    public function test_source_drift_keeps_submitted_version_for_head_doctor_return(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->createAttendance($employee->id, $assignment);
        $nurse = $this->user('head_nurse');
        $doctor = $this->user('head_doctor');
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated();
        DB::table('attendances')->where('roster_assignment_id', $assignment)->update(['version' => 2]);

        $this->actingAs($doctor)->postJson('/api/payroll-reports/approve', ['month' => '2026-12'])->assertStatus(409);
        $this->actingAs($nurse)->getJson('/api/payroll-reports?month=2026-12')->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.current_version', 1);
        $this->actingAs($doctor)->postJson('/api/payroll-reports/return', ['month' => '2026-12', 'reason' => 'Verificați modificarea sursei.'])->assertOk()->assertJsonPath('data.status', 'returned');
    }

    public function test_verified_estimate_and_nonzero_difference_do_not_block_submission(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->createAttendance($employee->id, $assignment);
        DB::table('attendances')->where('roster_assignment_id', $assignment)->update(['clock_out_estimated' => true, 'verified' => true]);

        $this->actingAs($this->user('head_nurse'))->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])
            ->assertCreated()->assertJsonPath('data.snapshot.submission_blockers', []);
    }

    public function test_unverified_estimate_blocks_submission_until_head_nurse_verifies_it(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->createAttendance($employee->id, $assignment);
        DB::table('attendances')->where('roster_assignment_id', $assignment)->update(['clock_out_estimated' => true, 'verified' => false]);
        $nurse = $this->user('head_nurse');

        $preview = $this->actingAs($nurse)->getJson('/api/payroll-reports?month=2026-12')->assertOk();
        $this->assertNotNull($preview->json('data.snapshot.summary.0.difference_minutes'));
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertUnprocessable();
        $attendanceId = (int) DB::table('attendances')->where('roster_assignment_id', $assignment)->value('id');
        $this->actingAs($nurse)->patchJson('/api/attendance/'.$attendanceId, ['verified' => true])->assertOk();
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated();
    }

    public function test_submitted_version_snapshot_is_immutable_in_postgresql(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->createAttendance($employee->id, $assignment);
        $submitted = $this->actingAs($this->user('head_nurse'))->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated();
        $versionId = (int) $submitted->json('data.versions.0.id');

        try {
            DB::table('pontaj_report_versions')->where('id', $versionId)->update(['snapshot' => json_encode(['changed' => true])]);
            $this->fail('PostgreSQL allowed a submitted report snapshot to change.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    private function publishedAssignment(): array
    {
        $employeeUser = $this->user('employee');
        $employee = Employee::query()->create(['user_id' => $employeeUser->id, 'professional_role_id' => DB::table('professional_roles')->value('id')]);
        $definition = DB::table('shift_definitions')->first();
        $shiftVersion = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->orderByDesc('version_number')->first();
        $occurrence = DB::table('shift_occurrences')->insertGetId(['shift_definition_id' => $definition->id, 'shift_definition_version_id' => $shiftVersion->id, 'roster_date' => '2026-12-14', 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        $roster = DB::table('monthly_rosters')->insertGetId(['roster_month' => '2026-12-01', 'status' => 'published', 'version' => 3, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $assignment = DB::table('roster_assignments')->insertGetId(['monthly_roster_id' => $roster, 'shift_occurrence_id' => $occurrence, 'place_key' => 'pontaj-test', 'employee_id' => $employee->id, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);

        return [$employee, $assignment];
    }

    private function createAttendance(int $employeeId, int $assignmentId): void
    {
        $assignment = DB::table('roster_assignments')->where('id', $assignmentId)->first();
        $occurrence = DB::table('shift_occurrences')->where('id', $assignment->shift_occurrence_id)->first();
        $version = DB::table('shift_definition_versions')->where('id', $occurrence->shift_definition_version_id)->first();
        $starts = Carbon::parse($occurrence->roster_date.' '.$version->starts_local, 'Europe/Bucharest');
        $ends = Carbon::parse($occurrence->roster_date.' '.$version->ends_local, 'Europe/Bucharest');
        if ($version->ends_next_day) $ends->addDay();
        Attendance::query()->create([
            'employee_id' => $employeeId, 'roster_assignment_id' => $assignmentId, 'monthly_roster_id' => $assignment->monthly_roster_id,
            'roster_version' => 3, 'shift_occurrence_id' => $assignment->shift_occurrence_id, 'place_key' => $assignment->place_key,
            'assignment_snapshot' => ['employee_id' => $employeeId, 'employee_name' => 'Employee', 'professional_role' => 'Asistent medical', 'roster_date' => '2026-12-14', 'shift' => 'Tură', 'starts_local' => $version->starts_local, 'ends_local' => $version->ends_local, 'ends_next_day' => (bool) $version->ends_next_day],
            'scheduled_starts_at' => $starts->utc(), 'scheduled_ends_at' => $ends->utc(), 'clocked_in_at' => $starts->copy()->addMinutes(3)->utc(),
            'clocked_out_at' => $ends->copy()->subMinutes(4)->utc(), 'verified' => true, 'verified_at' => now(), 'verified_by_user_id' => $this->user('head_nurse')->id,
        ]);
    }

    private function user(string $role): User
    {
        static $sequence = 0;
        $sequence++;
        $user = new User(['name' => ucfirst($role), 'email' => "payroll-{$role}-{$sequence}@example.test", 'password' => 'a-very-long-password-for-tests']);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
