<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Services\PayrollReportService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $attendance = $this->createAttendance($employee->id, $assignment);
        $nurse = $this->user('head_nurse');
        $doctor = $this->user('head_doctor');
        $submitted = $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.current_version', 1);
        $versionOne = $submitted->json('data.versions.0');
        $this->actingAs($doctor)->postJson('/api/payroll-reports/return', ['month' => '2026-12', 'reason' => 'Corectați prezența turei.'])->assertOk()->assertJsonPath('data.status', 'returned');
        $this->actingAs($nurse)->patchJson('/api/attendance/'.$attendance->id, ['verified' => true])->assertOk();
        $resubmitted = $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.current_version', 2);
        $this->assertSame($versionOne['snapshot'], $resubmitted->json('data.versions.0.snapshot'));
        $this->actingAs($doctor)->postJson('/api/payroll-reports/approve', ['month' => '2026-12'])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($nurse)->patchJson('/api/attendance/'.$attendance->id, ['verified' => false])->assertStatus(409);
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

    public function test_submitted_absence_lock_is_atomic_across_months_returned_unlocks_and_approved_remains_locked(): void
    {
        [$employee] = $this->publishedAssignment('2026-12-31');
        $nurse = $this->user('head_nurse');
        $preview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-31&end_date=2027-01-01')->assertOk();
        $group = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $employee->id, 'classification' => 'CM', 'start_date' => '2026-12-31', 'end_date' => '2027-01-01',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated();
        $absenceId = (int) $group->json('data.id');
        $this->setReportStatus('2026-12', 'submitted');

        $this->actingAs($nurse)->patchJson('/api/absences/'.$absenceId, [
            'expected_version' => 1, 'changes' => [['date' => '2027-01-01', 'classification' => 'CO']], 'remove_dates' => ['2026-12-31'],
        ])->assertStatus(409);
        $this->actingAs($nurse)->postJson('/api/absences/'.$absenceId.'/cancel', ['expected_version' => 1, 'dates' => ['2026-12-31']])->assertStatus(409);
        $this->assertDatabaseHas('classified_absences', ['id' => $absenceId, 'version' => 1, 'status' => 'active']);
        $this->assertDatabaseHas('classified_absence_days', ['classified_absence_id' => $absenceId, 'absence_date' => '2026-12-31', 'classification' => 'CM', 'status' => 'active']);
        $this->assertDatabaseHas('classified_absence_days', ['classified_absence_id' => $absenceId, 'absence_date' => '2027-01-01', 'classification' => 'CM', 'status' => 'active']);

        $otherMonthPreview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2027-02-01&end_date=2027-02-01')->assertOk();
        $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $employee->id, 'classification' => 'E', 'start_date' => '2027-02-01', 'end_date' => '2027-02-01',
            'preview_version' => $otherMonthPreview->json('data.preview_version'),
        ])->assertCreated();

        DB::table('pontaj_reports')->whereDate('report_month', '2026-12-01')->update(['status' => 'returned']);
        $this->actingAs($nurse)->patchJson('/api/absences/'.$absenceId, [
            'expected_version' => 1, 'changes' => [['date' => '2027-01-01', 'classification' => 'CO']], 'remove_dates' => ['2026-12-31'],
        ])->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.changed_dates.0', '2027-01-01');

        $this->setReportStatus('2027-01', 'approved');
        $this->actingAs($nurse)->postJson('/api/absences/'.$absenceId.'/cancel', ['expected_version' => 2, 'dates' => ['2027-01-01']])->assertStatus(409);
        $this->assertDatabaseHas('classified_absences', ['id' => $absenceId, 'version' => 2, 'status' => 'active']);
    }

    public function test_submitted_report_locks_legacy_absence_and_roster_input_replacement_without_partial_writes(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $nurse = $this->user('head_nurse');
        DB::table('roster_inputs')->insert(['employee_id' => $employee->id, 'roster_date' => '2026-12-10', 'mark' => 'C', 'created_at' => now(), 'updated_at' => now()]);
        $this->setReportStatus('2026-12', 'submitted');

        $this->actingAs($nurse)->postJson('/api/attendance/absences', ['assignment_id' => $assignment])->assertStatus(409);
        $this->actingAs($nurse)->putJson('/api/roster-inputs?month=2026-12', ['entries' => [
            ['employee_id' => $employee->id, 'date' => '2026-12-11', 'mark' => 'PA'],
        ]])->assertStatus(409);
        $this->assertDatabaseCount('attendance_absences', 0);
        $this->assertDatabaseHas('roster_inputs', ['employee_id' => $employee->id, 'roster_date' => '2026-12-10', 'mark' => 'C']);
        $this->assertDatabaseMissing('roster_inputs', ['employee_id' => $employee->id, 'roster_date' => '2026-12-11']);
        $this->actingAs($nurse)->postJson('/api/rosters/2026-12/revisions')->assertStatus(409);
    }

    public function test_classified_absence_source_drift_rejects_approval_and_keeps_submitted_snapshot(): void
    {
        [$employee] = $this->publishedAssignment('2026-12-31');
        $nurse = $this->user('head_nurse');
        $doctor = $this->user('head_doctor');
        $preview = $this->actingAs($nurse)->getJson('/api/absences/preview?employee_id='.$employee->id.'&start_date=2026-12-31&end_date=2026-12-31')->assertOk();
        $absence = $this->actingAs($nurse)->postJson('/api/absences', [
            'employee_id' => $employee->id, 'classification' => 'Ab.', 'start_date' => '2026-12-31', 'end_date' => '2026-12-31',
            'preview_version' => $preview->json('data.preview_version'),
        ])->assertCreated();
        $submitted = $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated();
        $fingerprint = $submitted->json('data.versions.0.source_fingerprint');
        DB::table('classified_absence_days')->where('classified_absence_id', $absence->json('data.id'))->update(['version' => 2]);

        $this->actingAs($doctor)->postJson('/api/payroll-reports/approve', ['month' => '2026-12'])->assertStatus(409);
        $this->actingAs($nurse)->getJson('/api/payroll-reports?month=2026-12')->assertOk()
            ->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.current_version', 1)
            ->assertJsonPath('data.versions.0.source_fingerprint', $fingerprint);
        $this->actingAs($doctor)->postJson('/api/payroll-reports/return', ['month' => '2026-12', 'reason' => 'Verificați versiunea absenței.'])->assertOk()->assertJsonPath('data.status', 'returned');
    }

    public function test_source_month_advisory_lock_serializes_independent_database_connections(): void
    {
        $connection = DB::connection();
        $connection->beginTransaction();
        app(PayrollReportService::class)->assertSourcesWritable('2027-04');
        $database = config('database.connections.pgsql');
        $other = new \PDO(
            "pgsql:host={$database['host']};port={$database['port']};dbname={$database['database']}",
            $database['username'], $database['password'], [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION],
        );

        $blocked = $other->query("SELECT pg_try_advisory_xact_lock(hashtext('p47-pontaj:2027-04'))")->fetchColumn();
        $this->assertFalse(in_array($blocked, [true, 1, '1', 't'], true));

        $connection->rollBack();
        $other->beginTransaction();
        $released = $other->query("SELECT pg_try_advisory_xact_lock(hashtext('p47-pontaj:2027-04'))")->fetchColumn();
        $this->assertTrue(in_array($released, [true, 1, '1', 't'], true));
        $other->rollBack();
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
        DB::table('attendances')->where('roster_assignment_id', $assignment)->update(['clock_out_estimated' => false, 'clocked_in_provenance' => 'estimated', 'verified' => false]);
        $nurse = $this->user('head_nurse');

        $preview = $this->actingAs($nurse)->getJson('/api/payroll-reports?month=2026-12')->assertOk();
        $this->assertNotNull($preview->json('data.snapshot.summary.0.difference_minutes'));
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertUnprocessable();
        $attendanceId = (int) DB::table('attendances')->where('roster_assignment_id', $assignment)->value('id');
        $this->actingAs($nurse)->patchJson('/api/attendance/'.$attendanceId, ['verified' => true])->assertOk()->assertJsonPath('data.clocked_in_provenance', 'estimated')->assertJsonPath('data.verified', true);
        $this->actingAs($nurse)->postJson('/api/payroll-reports/submit', ['month' => '2026-12'])->assertCreated();
        $record = DB::table('attendances')->where('id', $attendanceId)->first();
        $this->actingAs($nurse)->postJson('/api/attendance/verify-selection', ['items' => [[
            'assignment_id' => $assignment, 'attendance_id' => $attendanceId, 'expected_version' => (int) $record->version,
            'clocked_in_at' => $record->clocked_in_at, 'clocked_out_at' => $record->clocked_out_at,
        ]]])->assertStatus(409);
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

    private function publishedAssignment(string $date = '2026-12-14'): array
    {
        $employeeUser = $this->user('employee');
        $employee = Employee::query()->create(['user_id' => $employeeUser->id, 'professional_role_id' => DB::table('professional_roles')->value('id')]);
        $definition = DB::table('shift_definitions')->first();
        $shiftVersion = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->orderByDesc('version_number')->first();
        $occurrence = DB::table('shift_occurrences')->insertGetId(['shift_definition_id' => $definition->id, 'shift_definition_version_id' => $shiftVersion->id, 'roster_date' => $date, 'status' => 'published', 'created_at' => now(), 'updated_at' => now()]);
        $roster = DB::table('monthly_rosters')->insertGetId(['roster_month' => Carbon::parse($date)->startOfMonth()->toDateString(), 'status' => 'published', 'version' => 3, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $assignment = DB::table('roster_assignments')->insertGetId(['monthly_roster_id' => $roster, 'shift_occurrence_id' => $occurrence, 'place_key' => 'pontaj-test', 'employee_id' => $employee->id, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);

        return [$employee, $assignment];
    }

    private function createAttendance(int $employeeId, int $assignmentId): Attendance
    {
        $assignment = DB::table('roster_assignments')->where('id', $assignmentId)->first();
        $occurrence = DB::table('shift_occurrences')->where('id', $assignment->shift_occurrence_id)->first();
        $version = DB::table('shift_definition_versions')->where('id', $occurrence->shift_definition_version_id)->first();
        $starts = Carbon::parse($occurrence->roster_date.' '.$version->starts_local, 'Europe/Bucharest');
        $ends = Carbon::parse($occurrence->roster_date.' '.$version->ends_local, 'Europe/Bucharest');
        if ($version->ends_next_day) {
            $ends->addDay();
        }

        return Attendance::query()->create([
            'employee_id' => $employeeId, 'roster_assignment_id' => $assignmentId, 'monthly_roster_id' => $assignment->monthly_roster_id,
            'roster_version' => 3, 'shift_occurrence_id' => $assignment->shift_occurrence_id, 'place_key' => $assignment->place_key,
            'assignment_snapshot' => ['employee_id' => $employeeId, 'employee_name' => 'Employee', 'professional_role' => 'Asistent medical', 'roster_date' => $occurrence->roster_date, 'shift' => 'Tură', 'starts_local' => $version->starts_local, 'ends_local' => $version->ends_local, 'ends_next_day' => (bool) $version->ends_next_day],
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

    private function setReportStatus(string $month, string $status): void
    {
        DB::table('pontaj_reports')->insert([
            'report_month' => $month.'-01', 'status' => $status, 'current_version' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
