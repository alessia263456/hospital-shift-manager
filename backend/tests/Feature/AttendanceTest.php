<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=']);
        $this->seed();
        Carbon::setTestNow('2026-12-14 08:00:00 Europe/Bucharest');
    }

    public function test_admin_manages_shared_code_and_other_roles_never_receive_it(): void
    {
        $this->getJson('/api/attendance/code')->assertUnauthorized();
        foreach (['employee', 'head_nurse', 'head_doctor'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/attendance/code')->assertForbidden();
        }
        $this->actingAs($this->user('admin'))->getJson('/api/attendance/code')->assertOk()->assertJsonStructure(['data' => ['code', 'rotates_at']]);
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk()->assertJsonPath('data.code', '827364');
    }

    public function test_admin_can_replace_an_existing_daily_code(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->getJson('/api/attendance/code')->assertOk();

        $this->actingAs($admin)
            ->putJson('/api/attendance/code', ['code' => '827364'])
            ->assertOk()
            ->assertJsonPath('data.code', '827364');

        $this->actingAs($admin)
            ->getJson('/api/attendance/code')
            ->assertOk()
            ->assertJsonPath('data.code', '827364');
    }

    public function test_shared_code_rotates_on_the_europe_bucharest_day_boundary(): void
    {
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        Carbon::setTestNow('2026-12-15 00:00:00 Europe/Bucharest');
        $this->artisan('attendance:rotate-code')->assertSuccessful();
        $this->assertDatabaseHas('attendance_codes', ['id' => 1, 'local_date' => '2026-12-15']);
    }

    public function test_clock_code_attempts_are_rate_limited_per_signed_in_account(): void
    {
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        $employee = $this->user('employee');
        for ($attempt = 0; $attempt < 12; $attempt++) {
            $this->actingAs($employee)->postJson('/api/attendance/clock-in', ['assignment_id' => 1, 'code' => '111111'])->assertUnprocessable();
        }
        $this->actingAs($employee)->postJson('/api/attendance/clock-in', ['assignment_id' => 1, 'code' => '111111'])->assertStatus(429);
    }

    public function test_employee_clock_actions_are_owned_code_checked_and_idempotent(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $user = $employee->user;
        $admin = $this->user('admin');
        $otherUser = $this->user('employee');
        $otherEmployee = Employee::query()->create(['user_id' => $otherUser->id, 'professional_role_id' => DB::table('professional_roles')->value('id')]);
        $this->actingAs($admin)->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        $this->actingAs($otherUser)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])->assertForbidden();
        $this->actingAs($user)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '111111'])->assertUnprocessable();
        $this->actingAs($user)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])->assertCreated();
        $this->actingAs($user)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])->assertStatus(409);
        Carbon::setTestNow('2026-12-14 16:00:00 Europe/Bucharest');
        $this->actingAs($user)->postJson('/api/attendance/clock-out', ['assignment_id' => $assignment, 'code' => '827364'])->assertOk();
        $this->assertDatabaseCount('attendance_corrections', 0);
        $this->assertNotSame((int) $employee->id, (int) $otherEmployee->id);
    }

    public function test_head_nurse_can_clock_in_and_out_for_their_own_published_assignment(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $headNurse = $employee->user;
        $headNurse->application_role = 'head_nurse';
        $headNurse->save();
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();

        $this->actingAs($headNurse)
            ->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])
            ->assertCreated();

        Carbon::setTestNow('2026-12-14 16:00:00 Europe/Bucharest');
        $this->actingAs($headNurse)
            ->postJson('/api/attendance/clock-out', ['assignment_id' => $assignment, 'code' => '827364'])
            ->assertOk();

        $this->assertDatabaseHas('attendances', [
            'roster_assignment_id' => $assignment,
            'employee_id' => $employee->id,
            'clock_out_estimated' => false,
        ]);
    }

    public function test_clock_out_uses_local_wall_time_after_a_recent_clock_in(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();

        Carbon::setTestNow('2026-12-14 08:15:00 Europe/Bucharest');
        $clockIn = $this->actingAs($employee->user)
            ->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])
            ->assertCreated();

        Carbon::setTestNow('2026-12-14 08:16:00 Europe/Bucharest');
        $clockOut = $this->actingAs($employee->user)
            ->postJson('/api/attendance/clock-out', ['assignment_id' => $assignment, 'code' => '827364'])
            ->assertOk();

        $this->assertSame('2026-12-14T08:15:00+02:00', $clockIn->json('data.clocked_in_at'));
        $this->assertSame('2026-12-14T08:16:00+02:00', $clockOut->json('data.clocked_out_at'));
        $this->assertSame('2026-12-14T07:00:00+02:00', $clockOut->json('data.scheduled_starts_at'));
        $this->assertSame('2026-12-14T15:00:00+02:00', $clockOut->json('data.scheduled_ends_at'));
        $this->assertEquals(60, Carbon::parse($clockOut->json('data.clocked_in_at'))->diffInSeconds(Carbon::parse($clockOut->json('data.clocked_out_at'))));
    }

    public function test_overnight_shift_allows_clock_out_after_local_midnight_and_scheduled_end(): void
    {
        [$employee, $assignment] = $this->publishedAssignment('2026-12-14', ['starts' => '23:00:00', 'ends' => '07:00:00', 'overnight' => true]);
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();

        Carbon::setTestNow('2026-12-14 23:15:00 Europe/Bucharest');
        $this->actingAs($employee->user)
            ->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])
            ->assertCreated();

        Carbon::setTestNow('2026-12-15 07:01:00 Europe/Bucharest');
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        $clockOut = $this->actingAs($employee->user)
            ->postJson('/api/attendance/clock-out', ['assignment_id' => $assignment, 'code' => '827364'])
            ->assertOk();

        $this->assertSame('2026-12-14T23:15:00+02:00', $clockOut->json('data.clocked_in_at'));
        $this->assertSame('2026-12-15T07:01:00+02:00', $clockOut->json('data.clocked_out_at'));
        $this->assertSame('2026-12-14T23:00:00+02:00', $clockOut->json('data.scheduled_starts_at'));
        $this->assertSame('2026-12-15T07:00:00+02:00', $clockOut->json('data.scheduled_ends_at'));
    }

    public function test_head_nurse_can_estimate_correct_verify_and_record_absence_with_audit(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $admin = $this->user('admin');
        $this->actingAs($admin)->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        $this->actingAs($employee->user)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])->assertCreated();
        Carbon::setTestNow('2026-12-14 17:00:00 Europe/Bucharest');
        $this->artisan('attendance:estimate-missing-clock-outs')->assertSuccessful();
        $recordId = DB::table('attendances')->value('id');
        $this->actingAs($this->user('head_nurse'))->patchJson("/api/attendance/{$recordId}", ['verified' => true, 'clocked_out_at' => '2026-12-14T16:30:00+02:00'])->assertOk()->assertJsonPath('data.clocked_out_provenance', 'manually_corrected');
        $this->assertDatabaseCount('attendance_corrections', 1);
        $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/absences', ['assignment_id' => $assignment])->assertCreated();
        $this->assertDatabaseHas('attendance_absences', ['roster_assignment_id' => $assignment]);
        try {
            DB::transaction(fn () => DB::table('attendance_corrections')->where('attendance_id', $recordId)->update(['actor_user_id' => $admin->id]));
            $this->fail('Attendance correction history accepted an update.');
        } catch (QueryException) {
            $this->assertDatabaseCount('attendance_corrections', 1);
        }
    }

    public function test_head_nurse_can_manually_create_verified_attendance_when_both_punches_are_missing(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $headNurse = $this->user('head_nurse');
        Carbon::setTestNow('2026-12-14 16:00:00 Europe/Bucharest');

        $response = $this->actingAs($headNurse)->postJson('/api/attendance/manual', [
            'assignment_id' => $assignment,
            'clocked_in_at' => '2026-12-14T07:05:00+02:00',
            'clocked_out_at' => '2026-12-14T15:10:00+02:00',
            'verified' => true,
        ])->assertCreated()
            ->assertJsonPath('data.employee_id', (int) $employee->id)
            ->assertJsonPath('data.clocked_in_at', '2026-12-14T07:05:00+02:00')
            ->assertJsonPath('data.clocked_out_at', '2026-12-14T15:10:00+02:00')
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('data.verified_by_user_id', (int) $headNurse->id)
            ->assertJsonCount(1, 'data.corrections');

        $recordId = $response->json('data.id');
        $this->assertDatabaseHas('attendance_corrections', [
            'attendance_id' => $recordId,
            'attendance_version' => 1,
            'actor_user_id' => $headNurse->id,
        ]);
        $this->assertSame(null, $response->json('data.corrections.0.previous.clocked_in_at'));
        $this->assertSame('2026-12-14T07:05:00+02:00', $response->json('data.corrections.0.replacement.clocked_in_at'));
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_manual_schedule_suggestions_keep_estimated_provenance_after_verification(): void
    {
        [, $assignment] = $this->publishedAssignment();
        Carbon::setTestNow('2026-12-14 16:00:00 Europe/Bucharest');

        $response = $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/manual', [
            'assignment_id' => $assignment,
            'clocked_in_at' => '2026-12-14T07:00:00+02:00',
            'clocked_out_at' => '2026-12-14T15:00:00+02:00',
            'verified' => true,
        ])->assertCreated()
            ->assertJsonPath('data.verified', true)
            ->assertJsonPath('data.clocked_in_provenance', 'estimated')
            ->assertJsonPath('data.clocked_out_provenance', 'estimated');

        $this->actingAs($this->user('head_nurse'))->patchJson('/api/attendance/'.$response->json('data.id'), [
            'clocked_in_at' => '2026-12-14T07:08:00+02:00',
            'verified' => true,
        ])->assertOk()
            ->assertJsonPath('data.clocked_in_provenance', 'manually_corrected')
            ->assertJsonPath('data.clocked_out_provenance', 'estimated')
            ->assertJsonPath('data.verified', true);

        $this->assertSame('estimated', $response->json('data.corrections.0.replacement.clocked_in_provenance'));
    }

    public function test_bulk_attendance_verification_is_atomic_and_head_nurse_only(): void
    {
        [, $first] = $this->publishedAssignment('2026-12-14');
        [, $second] = $this->publishedAssignment('2026-12-15');
        Carbon::setTestNow('2026-12-16 16:00:00 Europe/Bucharest');
        $items = [
            ['assignment_id' => $first, 'attendance_id' => null, 'expected_version' => null, 'clocked_in_at' => '2026-12-14T07:00:00+02:00', 'clocked_out_at' => '2026-12-14T15:00:00+02:00'],
            ['assignment_id' => $second, 'attendance_id' => null, 'expected_version' => null, 'clocked_in_at' => '2026-12-15T07:00:00+02:00', 'clocked_out_at' => '2026-12-15T06:00:00+02:00'],
        ];

        $this->actingAs($this->user('employee'))->postJson('/api/attendance/verify-selection', ['items' => $items])->assertForbidden();
        $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/verify-selection', ['items' => $items])->assertUnprocessable();
        $this->assertDatabaseCount('attendances', 0);

        $items[1]['clocked_out_at'] = '2026-12-15T15:00:00+02:00';
        $items[1]['attendance_id'] = 999;
        $items[1]['expected_version'] = 1;
        $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/verify-selection', ['items' => $items])->assertStatus(409);
        $this->assertDatabaseCount('attendances', 0);

        $items[1]['attendance_id'] = null;
        $items[1]['expected_version'] = null;
        $response = $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/verify-selection', ['items' => $items])->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame('estimated', $response->json('data.0.clocked_in_provenance'));
        $this->assertTrue($response->json('data.0.verified'));
        $this->assertDatabaseCount('attendance_corrections', 2);
    }

    public function test_bulk_verification_never_overwrites_a_recorded_punch(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        Carbon::setTestNow('2026-12-14 08:10:00 Europe/Bucharest');
        $this->actingAs($employee->user)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])->assertCreated();
        Carbon::setTestNow('2026-12-14 16:00:00 Europe/Bucharest');
        $this->artisan('attendance:estimate-missing-clock-outs')->assertSuccessful();
        $attendance = DB::table('attendances')->where('roster_assignment_id', $assignment)->first();

        $this->actingAs($this->user('head_nurse'))->postJson('/api/attendance/verify-selection', ['items' => [[
            'assignment_id' => $assignment,
            'attendance_id' => (int) $attendance->id,
            'expected_version' => (int) $attendance->version,
            'clocked_in_at' => '2026-12-14T08:11:00+02:00',
            'clocked_out_at' => '2026-12-14T15:00:00+02:00',
        ]]])->assertStatus(409);

        $this->assertDatabaseHas('attendances', ['id' => $attendance->id, 'verified' => false, 'clocked_in_provenance' => 'recorded', 'clocked_out_provenance' => 'estimated']);
    }

    public function test_manual_attendance_requires_head_nurse_ended_assignment_valid_order_and_explicit_verification(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $payload = [
            'assignment_id' => $assignment,
            'clocked_in_at' => '2026-12-14T07:05:00+02:00',
            'clocked_out_at' => '2026-12-14T15:10:00+02:00',
            'verified' => true,
        ];
        $this->actingAs($employee->user)->postJson('/api/attendance/manual', $payload)->assertForbidden();
        $this->actingAs($this->user('head_doctor'))->postJson('/api/attendance/manual', $payload)->assertForbidden();

        $headNurse = $this->user('head_nurse');
        $this->actingAs($headNurse)->postJson('/api/attendance/manual', [...$payload, 'clocked_out_at' => '2026-12-14T06:55:00+02:00'])->assertUnprocessable();
        $this->actingAs($headNurse)->postJson('/api/attendance/manual', [...$payload, 'verified' => false])->assertUnprocessable();
        $this->assertDatabaseCount('attendances', 0);

        Carbon::setTestNow('2026-12-14 14:59:59 Europe/Bucharest');
        $this->actingAs($headNurse)->postJson('/api/attendance/manual', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('attendances', 0);

        Carbon::setTestNow('2026-12-14 16:00:00 Europe/Bucharest');
        $this->actingAs($headNurse)->postJson('/api/attendance/manual', $payload)->assertCreated();
        $this->actingAs($headNurse)->postJson('/api/attendance/manual', $payload)->assertStatus(409);
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_attendance_reads_check_roles_on_month_and_direct_lookup(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        $this->actingAs($employee->user)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])->assertCreated();
        $recordId = DB::table('attendances')->value('id');
        foreach (['head_doctor', 'admin'] as $role) {
            $this->actingAs($this->user($role))->getJson('/api/attendance?month=2026-12')->assertForbidden();
        }
        $this->actingAs($this->user('head_nurse'))->getJson('/api/attendance?month=2026-12')->assertOk();
        $this->actingAs($employee->user)->getJson('/api/attendance?month=2026-12')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->user('head_nurse'))->getJson("/api/attendance/{$recordId}")->assertOk();
        $this->actingAs($employee->user)->getJson("/api/attendance/{$recordId}")->assertOk();
        $this->actingAs($this->user('head_doctor'))->getJson("/api/attendance/{$recordId}")->assertForbidden();
        $otherUser = $this->user('employee');
        Employee::query()->create(['user_id' => $otherUser->id, 'professional_role_id' => DB::table('professional_roles')->value('id')]);
        $this->actingAs($otherUser)->getJson('/api/attendance?month=2026-12')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($otherUser)->getJson("/api/attendance/{$recordId}")->assertForbidden();
        $this->assertDatabaseHas('attendances', ['employee_id' => $employee->id, 'roster_assignment_id' => $assignment]);
    }

    public function test_month_read_keeps_overnight_assignment_at_its_start_month(): void
    {
        [$employee] = $this->publishedAssignment('2027-01-31', ['starts' => '20:00:00', 'ends' => '04:00:00', 'overnight' => true]);
        $response = $this->actingAs($this->user('head_nurse'))->getJson('/api/attendance?month=2027-01')->assertOk();
        $this->assertSame('2027-01-31', $response->json('data.0.assignment.roster_date'));
        $this->assertSame('2027-02-01T04:00:00+02:00', $response->json('data.0.assignment.ends_at'));
        $this->assertSame((int) $employee->id, $response->json('data.0.employee.id'));
        $this->assertNull($response->json('data.0.attendance'));
        $this->assertSame('scheduled', $response->json('data.0.status'));
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_later_roster_assignment_replacement_does_not_erase_historical_attendance(): void
    {
        [$employee, $assignment] = $this->publishedAssignment();
        $this->actingAs($this->user('admin'))->putJson('/api/attendance/code', ['code' => '827364'])->assertOk();
        $this->actingAs($employee->user)->postJson('/api/attendance/clock-in', ['assignment_id' => $assignment, 'code' => '827364'])->assertCreated();
        $attendanceId = DB::table('attendances')->value('id');
        DB::table('roster_assignments')->where('id', $assignment)->delete();

        $response = $this->actingAs($this->user('head_nurse'))->getJson('/api/attendance?month=2026-12')->assertOk();
        $this->assertSame((int) $attendanceId, $response->json('data.0.attendance.id'));
        $this->assertSame((int) $employee->id, $response->json('data.0.attendance.assignment.employee_id'));
        $this->assertSame(3, $response->json('data.0.attendance.assignment.roster_version'));
    }

    public function test_shift_with_no_clock_actions_remains_unrecorded_after_scheduled_end(): void
    {
        $this->publishedAssignment('2026-12-14', ['starts' => '07:00:00', 'ends' => '15:00:00', 'overnight' => false]);
        Carbon::setTestNow('2026-12-14 23:00:00 Europe/Bucharest');
        $row = $this->actingAs($this->user('head_nurse'))->getJson('/api/attendance?month=2026-12')->assertOk()->json('data.0');
        $this->assertNull($row['attendance']);
        $this->assertSame('not_recorded', $row['status']);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_scheduled_datetimes_follow_europe_bucharest_daylight_saving_offsets(): void
    {
        $this->publishedAssignment('2027-03-28', ['starts' => '00:00:00', 'ends' => '08:00:00', 'overnight' => false]);
        $row = $this->actingAs($this->user('head_nurse'))->getJson('/api/attendance?month=2027-03')->assertOk()->json('data.0.assignment');
        $this->assertSame('2027-03-28T00:00:00+02:00', $row['starts_at']);
        $this->assertSame('2027-03-28T08:00:00+03:00', $row['ends_at']);
        $this->assertSame(7 * 3600, (int) Carbon::parse($row['starts_at'])->diffInSeconds(Carbon::parse($row['ends_at'])));
    }

    public function test_scheduled_datetimes_follow_the_autumn_daylight_saving_transition(): void
    {
        $this->publishedAssignment('2026-10-25', ['starts' => '00:00:00', 'ends' => '08:00:00', 'overnight' => false]);
        $row = $this->actingAs($this->user('head_nurse'))->getJson('/api/attendance?month=2026-10')->assertOk()->json('data.0.assignment');
        $this->assertSame('2026-10-25T00:00:00+03:00', $row['starts_at']);
        $this->assertSame('2026-10-25T08:00:00+02:00', $row['ends_at']);
        $this->assertSame(9 * 3600, (int) Carbon::parse($row['starts_at'])->diffInSeconds(Carbon::parse($row['ends_at'])));
    }

    private function publishedAssignment(string $date = '2026-12-14', ?array $schedule = null): array
    {
        $user = $this->user('employee');
        $employee = Employee::query()->create(['user_id' => $user->id, 'professional_role_id' => DB::table('professional_roles')->value('id')]);
        $definition = DB::table('shift_definitions')->first();
        $version = DB::table('shift_definition_versions')->where('shift_definition_id', $definition->id)->orderByDesc('version_number')->first();
        if ($schedule !== null) {
            DB::table('shift_definition_versions')->where('id', $version->id)->update(['starts_local' => $schedule['starts'], 'ends_local' => $schedule['ends'], 'ends_next_day' => $schedule['overnight']]);
        }
        $occurrence = DB::table('shift_occurrences')->insertGetId([
            'shift_definition_id' => $definition->id, 'shift_definition_version_id' => $version->id, 'roster_date' => $date, 'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $month = substr($date, 0, 7).'-01';
        $roster = DB::table('monthly_rosters')->where('roster_month', $month)->value('id');
        if ($roster === null) {
            $roster = DB::table('monthly_rosters')->insertGetId(['roster_month' => $month, 'status' => 'published', 'version' => 3, 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        $assignment = DB::table('roster_assignments')->insertGetId(['monthly_roster_id' => $roster, 'shift_occurrence_id' => $occurrence, 'place_key' => 'attendance-test-'.$date, 'employee_id' => $employee->id, 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);

        return [$employee, $assignment];
    }

    private function user(string $role): User
    {
        static $sequence = 0;
        $sequence++;

        $user = new User(['name' => ucfirst($role), 'email' => "attendance-{$role}-{$sequence}@example.test", 'password' => 'a-very-long-password-for-tests']);
        $user->application_role = $role;
        $user->save();

        return $user;
    }
}
