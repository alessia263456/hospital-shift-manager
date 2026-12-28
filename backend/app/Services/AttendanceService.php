<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\RosterAssignment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class AttendanceService
{
    private const TIMEZONE = 'Europe/Bucharest';

    public function currentCode(): array
    {
        return DB::transaction(function (): array {
            $row = $this->lockDailyCode();

            return ['code' => Crypt::decryptString($row->encrypted_code), 'rotates_at' => Carbon::parse($row->local_date, self::TIMEZONE)->addDay()->startOfDay()->toIso8601String()];
        }, 3);
    }

    public function rotateDailyCode(): void
    {
        DB::transaction(fn () => $this->lockDailyCode(), 3);
    }

    public function setCode(string $code): array
    {
        return DB::transaction(function () use ($code): array {
            $row = $this->lockDailyCode();
            DB::table('attendance_codes')->where('id', 1)->update([
                'encrypted_code' => Crypt::encryptString($code),
                'code_hash' => $this->codeHash($code),
                'updated_at' => now(),
            ]);

            return ['code' => $code, 'rotates_at' => Carbon::parse($row->local_date, self::TIMEZONE)->addDay()->startOfDay()->toIso8601String()];
        }, 3);
    }

    public function clock(string $action, int $assignmentId, string $code, User $user): Attendance
    {
        // Persist a date rollover even when the subsequent request is rejected for a stale code.
        DB::transaction(fn () => $this->lockDailyCode(), 3);

        return DB::transaction(function () use ($action, $assignmentId, $code, $user): Attendance {
            $activeCode = $this->lockDailyCode();
            abort_unless(hash_equals($activeCode->code_hash, $this->codeHash($code)), 422, 'Codul de prezență este invalid sau a expirat.');
            $employee = Employee::query()->where('user_id', $user->id)->firstOrFail();
            $assignment = RosterAssignment::query()->whereKey($assignmentId)->firstOrFail();
            app(PayrollReportService::class)->assertSourcesWritable(Carbon::parse(DB::table('monthly_rosters')->where('id', $assignment->monthly_roster_id)->value('roster_month'))->format('Y-m'));
            MonthlyRoster::query()->whereKey($assignment->monthly_roster_id)->lockForUpdate()->firstOrFail();
            $assignment = RosterAssignment::query()->with(['roster', 'occurrence.version'])->whereKey($assignmentId)->lockForUpdate()->firstOrFail();
            abort_unless((int) $assignment->employee_id === (int) $employee->id && $assignment->roster?->status === 'published' && $assignment->occurrence?->status === 'published', 403, 'Puteți înregistra prezența doar pentru propria tură publicată.');
            $employee->loadMissing('professionalRole');
            $assignment->occurrence->version->loadMissing('definition');
            $starts = $this->scheduledStart($assignment);
            $ends = $this->scheduledEnd($assignment);
            $attendance = Attendance::query()->where('roster_assignment_id', $assignment->id)->lockForUpdate()->first();
            if ($action === 'in') {
                abort_if($attendance !== null, 409, 'Pontarea de intrare pentru această tură a fost deja înregistrată.');
                abort_if(Carbon::now(self::TIMEZONE)->lt($starts), 422, 'Pontarea de intrare nu este disponibilă înainte de începerea turei.');
                abort_if(Carbon::now(self::TIMEZONE)->gte($ends), 422, 'Pontarea de intrare nu mai este disponibilă după încheierea turei.');
                $attendance = Attendance::query()->create([
                    'employee_id' => $employee->id,
                    'roster_assignment_id' => $assignment->id,
                    'monthly_roster_id' => $assignment->monthly_roster_id,
                    'roster_version' => $assignment->roster->version,
                    'shift_occurrence_id' => $assignment->shift_occurrence_id,
                    'place_key' => $assignment->place_key,
                    'assignment_snapshot' => $this->assignmentSnapshot($assignment, $employee),
                    'scheduled_starts_at' => $starts->copy()->utc(),
                    'scheduled_ends_at' => $ends->copy()->utc(),
                    'clocked_in_at' => Carbon::now('UTC'),
                    'clocked_in_provenance' => 'recorded',
                ]);

                return $attendance;
            }
            abort_if($attendance === null || $attendance->clocked_in_at === null, 409, 'Înregistrați pontarea de intrare înainte de ieșire.');
            abort_if($attendance->clocked_out_at !== null, 409, 'Pontarea de ieșire pentru această tură a fost deja înregistrată.');
            abort_if(Carbon::now('UTC')->lt($attendance->clocked_in_at), 422, 'Ora de ieșire trebuie să fie după ora de intrare.');
            $attendance->clocked_out_at = Carbon::now('UTC');
            $attendance->clock_out_estimated = false;
            $attendance->clocked_out_provenance = 'recorded';
            $attendance->save();

            return $attendance;
        }, 3);
    }

    public function estimateMissingClockOuts(): int
    {
        $ids = Attendance::query()->whereNotNull('clocked_in_at')->whereNull('clocked_out_at')->where('scheduled_ends_at', '<=', Carbon::now('UTC'))->pluck('id');
        $updated = 0;
        foreach ($ids as $id) {
            $updated += DB::transaction(function () use ($id): int {
                $attendance = Attendance::query()->whereKey($id)->firstOrFail();
                app(PayrollReportService::class)->assertAttendanceWritable($attendance);
                $attendance = Attendance::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if ($attendance->clocked_in_at === null || $attendance->clocked_out_at !== null || $attendance->scheduled_ends_at->gt(Carbon::now('UTC'))) {
                    return 0;
                }
                $attendance->fill(['clocked_out_at' => $attendance->scheduled_ends_at, 'clock_out_estimated' => true, 'clocked_out_provenance' => 'estimated', 'verified' => false, 'verified_at' => null, 'verified_by_user_id' => null, 'version' => $attendance->version + 1])->save();

                return 1;
            }, 3);
        }

        return $updated;
    }

    public function correct(Attendance $attendance, array $data, User $actor): Attendance
    {
        return DB::transaction(function () use ($attendance, $data, $actor): Attendance {
            $source = Attendance::query()->whereKey($attendance->id)->firstOrFail();
            app(PayrollReportService::class)->assertAttendanceWritable($source);
            $attendance = Attendance::query()->whereKey($attendance->id)->lockForUpdate()->firstOrFail();
            abort_if($attendance->scheduled_ends_at->gt(Carbon::now('UTC')), 422, 'Prezența poate fi corectată doar după încheierea turei.');
            $this->assertNoAbsence($attendance->roster_assignment_id, $attendance->employee_id);
            $previous = $this->attendanceState($attendance);
            $clockOutCorrected = array_key_exists('clocked_out_at', $data);
            foreach (['clocked_in_at', 'clocked_out_at'] as $field) {
                if (array_key_exists($field, $data)) {
                    $next = $data[$field] === null ? null : Carbon::parse($data[$field])->utc();
                    $provenanceField = str_replace('_at', '', $field).'_provenance';
                    if (($attendance->{$field} === null) !== ($next === null) || ($attendance->{$field} !== null && $next !== null && ! $attendance->{$field}->equalTo($next))) {
                        $attendance->{$field} = $next;
                        $attendance->{$provenanceField} = $next === null ? 'recorded' : 'manually_corrected';
                    }
                }
            }
            if (array_key_exists('verified', $data)) {
                $attendance->verified = (bool) $data['verified'];
                $attendance->verified_at = $attendance->verified ? Carbon::now('UTC') : null;
                $attendance->verified_by_user_id = $attendance->verified ? $actor->id : null;
            }
            if ($clockOutCorrected) {
                $attendance->clock_out_estimated = $attendance->clocked_out_provenance === 'estimated';
            }
            abort_if($attendance->clocked_in_at === null && $attendance->clocked_out_at !== null, 422, 'Înregistrați sau corectați ora de intrare înainte de ora de ieșire.');
            abort_if($attendance->clocked_in_at !== null && $attendance->clocked_out_at !== null && $attendance->clocked_out_at->lte($attendance->clocked_in_at), 422, 'Ora de ieșire trebuie să fie după ora de intrare.');
            abort_if($attendance->verified && ($attendance->clocked_in_at === null || $attendance->clocked_out_at === null), 422, 'Verificați înregistrarea doar după ce ambele ore sunt completate.');
            $replacement = $this->attendanceState($attendance);
            if ($previous !== $replacement) {
                $attendance->version++;
                $attendance->last_corrected_at = Carbon::now('UTC');
                AttendanceCorrection::query()->create(['attendance_id' => $attendance->id, 'attendance_version' => $attendance->version, 'previous_values' => $previous, 'replacement_values' => $replacement, 'actor_user_id' => $actor->id]);
            }
            $attendance->save();

            return $attendance->load('corrections');
        }, 3);
    }

    public function recordManually(int $assignmentId, array $data, User $actor): Attendance
    {
        return DB::transaction(function () use ($assignmentId, $data, $actor): Attendance {
            $assignment = RosterAssignment::query()->findOrFail($assignmentId);
            app(PayrollReportService::class)->assertSourcesWritable(Carbon::parse(DB::table('monthly_rosters')->where('id', $assignment->monthly_roster_id)->value('roster_month'))->format('Y-m'));
            MonthlyRoster::query()->whereKey($assignment->monthly_roster_id)->lockForUpdate()->firstOrFail();
            $assignment = RosterAssignment::query()->with(['roster', 'employee.user', 'employee.professionalRole', 'occurrence.version.definition'])
                ->whereKey($assignmentId)->lockForUpdate()->firstOrFail();
            abort_unless($assignment->roster?->status === 'published' && $assignment->occurrence?->status === 'published' && $assignment->employee !== null, 422, 'Prezența poate fi completată doar pentru o tură publicată și atribuită.');
            $this->assertNoAbsence($assignment->id, $assignment->employee_id);

            $starts = $this->scheduledStart($assignment);
            $ends = $this->scheduledEnd($assignment);
            abort_if(Carbon::now(self::TIMEZONE)->lt($ends), 422, 'Prezența poate fi completată după încheierea turei.');
            abort_if(Attendance::query()->where('roster_assignment_id', $assignment->id)->lockForUpdate()->exists(), 409, 'Există deja o înregistrare de prezență pentru această tură.');

            $clockedInAt = Carbon::parse($data['clocked_in_at'])->utc();
            $clockedOutAt = Carbon::parse($data['clocked_out_at'])->utc();
            abort_if($clockedOutAt->lte($clockedInAt), 422, 'Ora de ieșire trebuie să fie după ora de intrare.');
            $now = Carbon::now('UTC');
            $employee = $assignment->employee;
            $record = Attendance::query()->create([
                'employee_id' => $employee->id,
                'roster_assignment_id' => $assignment->id,
                'monthly_roster_id' => $assignment->monthly_roster_id,
                'roster_version' => $assignment->roster->version,
                'shift_occurrence_id' => $assignment->shift_occurrence_id,
                'place_key' => $assignment->place_key,
                'assignment_snapshot' => $this->assignmentSnapshot($assignment, $employee),
                'scheduled_starts_at' => $starts->copy()->utc(),
                'scheduled_ends_at' => $ends->copy()->utc(),
                'clocked_in_at' => $clockedInAt,
                'clocked_out_at' => $clockedOutAt,
                'clocked_in_provenance' => $clockedInAt->equalTo($starts) ? 'estimated' : 'manually_corrected',
                'clocked_out_provenance' => $clockedOutAt->equalTo($ends) ? 'estimated' : 'manually_corrected',
                'clock_out_estimated' => $clockedOutAt->equalTo($ends),
                'verified' => true,
                'verified_at' => $now,
                'verified_by_user_id' => $actor->id,
                'last_corrected_at' => $now,
                'version' => 1,
            ]);
            AttendanceCorrection::query()->create([
                'attendance_id' => $record->id,
                'attendance_version' => 1,
                'previous_values' => ['clocked_in_at' => null, 'clocked_out_at' => null, 'clocked_in_provenance' => null, 'clocked_out_provenance' => null, 'clock_out_estimated' => false, 'verified' => false],
                'replacement_values' => $this->attendanceState($record),
                'actor_user_id' => $actor->id,
            ]);

            return $record;
        }, 3);
    }

    public function verifySelection(array $items, User $actor): array
    {
        return DB::transaction(function () use ($items, $actor): array {
            $assignmentIds = array_column($items, 'assignment_id');
            $months = DB::table('roster_assignments as ra')->join('monthly_rosters as mr', 'mr.id', '=', 'ra.monthly_roster_id')
                ->whereIn('ra.id', $assignmentIds)->distinct()->pluck('mr.roster_month');
            abort_if($months->count() !== 1, 422, 'Verificarea în grup trebuie să includă ture din aceeași lună.');
            app(PayrollReportService::class)->assertSourcesWritable(Carbon::parse($months->first())->format('Y-m'));
            $records = [];
            foreach ($items as $item) {
                $assignment = RosterAssignment::query()->with(['roster', 'occurrence.version.definition', 'employee.user', 'employee.professionalRole'])
                    ->whereKey($item['assignment_id'])->lockForUpdate()->firstOrFail();
                abort_unless($assignment->roster?->status === 'published' && $assignment->occurrence?->status === 'published' && $assignment->employee !== null, 409, 'Tura nu mai este publicată sau atribuită.');
                abort_if($this->scheduledEnd($assignment)->gt(Carbon::now(self::TIMEZONE)), 422, 'Verificarea în grup este disponibilă doar după încheierea turei.');
                $this->assertNoAbsence($assignment->id, $assignment->employee_id);
                $current = Attendance::query()->where('roster_assignment_id', $assignment->id)->lockForUpdate()->first();
                if ($item['attendance_id'] === null) {
                    abort_if($current !== null || $item['expected_version'] !== null, 409, 'Înregistrarea s-a schimbat. Reîncărcați prezențele.');
                    $records[] = $this->recordManually($assignment->id, [
                        'clocked_in_at' => $item['clocked_in_at'], 'clocked_out_at' => $item['clocked_out_at'], 'verified' => true,
                    ], $actor)->load('corrections');

                    continue;
                }
                abort_if($current === null || (int) $current->id !== (int) $item['attendance_id'] || (int) $current->version !== (int) $item['expected_version'], 409, 'Înregistrarea s-a schimbat. Reîncărcați prezențele.');
                abort_if($current->verified, 409, 'Înregistrarea a fost deja verificată.');
                foreach (['clocked_in_at', 'clocked_out_at'] as $field) {
                    $provenanceField = str_replace('_at', '', $field).'_provenance';
                    abort_if($current->{$field} !== null && $current->{$provenanceField} !== 'estimated' && ! $current->{$field}->equalTo(Carbon::parse($item[$field])->utc()), 409, 'Pontarea înregistrată s-a schimbat și nu poate fi suprascrisă în grup.');
                }
                abort_if(Carbon::parse($item['clocked_out_at'])->lte(Carbon::parse($item['clocked_in_at'])), 422, 'Ora de ieșire trebuie să fie după ora de intrare.');
                $records[] = $this->correct($current, [
                    'clocked_in_at' => $item['clocked_in_at'], 'clocked_out_at' => $item['clocked_out_at'], 'verified' => true,
                ], $actor);
            }

            return array_map(fn (Attendance $record): array => $this->attendanceData($record->load('corrections')), $records);
        }, 3);
    }

    public function attendanceData(Attendance $attendance): array
    {
        return ['id' => (int) $attendance->id, 'employee_id' => (int) $attendance->employee_id, 'assignment' => $attendance->assignment_snapshot, 'scheduled_starts_at' => $this->localTimestamp($attendance->scheduled_starts_at), 'scheduled_ends_at' => $this->localTimestamp($attendance->scheduled_ends_at), 'clocked_in_at' => $this->localTimestamp($attendance->clocked_in_at), 'clocked_out_at' => $this->localTimestamp($attendance->clocked_out_at), 'clocked_in_provenance' => $attendance->clocked_in_provenance, 'clocked_out_provenance' => $attendance->clocked_out_provenance, 'clock_out_estimated' => (bool) $attendance->clock_out_estimated, 'verified' => (bool) $attendance->verified, 'verified_at' => $this->localTimestamp($attendance->verified_at), 'verified_by_user_id' => $attendance->verified_by_user_id === null ? null : (int) $attendance->verified_by_user_id, 'last_corrected_at' => $this->localTimestamp($attendance->last_corrected_at), 'version' => (int) $attendance->version, 'corrections' => $attendance->corrections->map(fn ($c) => ['version' => $c->attendance_version, 'previous' => $c->previous_values, 'replacement' => $c->replacement_values, 'actor_user_id' => (int) $c->actor_user_id, 'created_at' => $this->localTimestamp($c->created_at)])->all()];
    }

    private function attendanceState(Attendance $attendance): array
    {
        return [
            'clocked_in_at' => $this->localTimestamp($attendance->clocked_in_at),
            'clocked_out_at' => $this->localTimestamp($attendance->clocked_out_at),
            'clocked_in_provenance' => $attendance->clocked_in_provenance,
            'clocked_out_provenance' => $attendance->clocked_out_provenance,
            'clock_out_estimated' => (bool) $attendance->clock_out_estimated,
            'verified' => (bool) $attendance->verified,
        ];
    }

    private function assertNoAbsence(int $assignmentId, int $employeeId): void
    {
        abort_if(DB::table('attendance_absences')->where('roster_assignment_id', $assignmentId)->where('employee_id', $employeeId)->exists(), 409, 'Absența înregistrată nu poate fi verificată ca timp lucrat.');
        $classified = DB::table('classified_absence_assignments as caa')
            ->join('classified_absences as ca', 'ca.id', '=', 'caa.classified_absence_id')
            ->join('classified_absence_days as cad', 'cad.id', '=', 'caa.classified_absence_day_id')
            ->where('caa.roster_assignment_id', $assignmentId)->where('caa.original_employee_id', $employeeId)
            ->where('ca.status', 'active')->where('cad.status', 'active')->exists();
        abort_if($classified, 409, 'Absența clasificată nu poate fi verificată ca timp lucrat.');
    }

    private function localTimestamp(?\DateTimeInterface $timestamp): ?string
    {
        return $timestamp === null ? null : Carbon::instance($timestamp)->setTimezone(self::TIMEZONE)->toIso8601String();
    }

    private function lockDailyCode(): object
    {
        $today = Carbon::now(self::TIMEZONE)->toDateString();
        $initialCode = (string) random_int(100000, 999999);
        DB::table('attendance_codes')->insertOrIgnore(['id' => 1, 'encrypted_code' => Crypt::encryptString($initialCode), 'code_hash' => $this->codeHash($initialCode), 'local_date' => $today, 'created_at' => now(), 'updated_at' => now()]);
        $row = DB::table('attendance_codes')->where('id', 1)->lockForUpdate()->first();
        if ($row->local_date !== $today) {
            $code = (string) random_int(100000, 999999);
            DB::table('attendance_codes')->where('id', 1)->update(['encrypted_code' => Crypt::encryptString($code), 'code_hash' => $this->codeHash($code), 'local_date' => $today, 'updated_at' => now()]);
            $row = DB::table('attendance_codes')->where('id', 1)->first();
        }

        return $row;
    }

    private function codeHash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function scheduledStart(RosterAssignment $assignment): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d H:i:s', $assignment->occurrence->roster_date->toDateString().' '.substr((string) $assignment->occurrence->version->starts_local, 0, 8), self::TIMEZONE);
    }

    private function assignmentSnapshot(RosterAssignment $assignment, Employee $employee): array
    {
        $employee->loadMissing('user', 'professionalRole');
        $assignment->occurrence->version->loadMissing('definition');

        return [
            'employee_id' => (int) $employee->id,
            'employee_name' => $employee->user->name,
            'professional_role_id' => (int) $employee->professionalRole->id,
            'professional_role' => $employee->professionalRole->name,
            'roster_assignment_id' => (int) $assignment->id,
            'monthly_roster_id' => (int) $assignment->monthly_roster_id,
            'roster_version' => (int) $assignment->roster->version,
            'shift_occurrence_id' => (int) $assignment->shift_occurrence_id,
            'place_key' => $assignment->place_key,
            'roster_date' => $assignment->occurrence->roster_date->toDateString(),
            'shift_version_id' => (int) $assignment->occurrence->shift_definition_version_id,
            'shift' => $assignment->occurrence->version->definition->name,
            'starts_local' => (string) $assignment->occurrence->version->starts_local,
            'ends_local' => (string) $assignment->occurrence->version->ends_local,
            'ends_next_day' => (bool) $assignment->occurrence->version->ends_next_day,
        ];
    }

    private function scheduledEnd(RosterAssignment $assignment): Carbon
    {
        $date = $assignment->occurrence->roster_date->toDateString();
        if ($assignment->occurrence->version->ends_next_day) {
            $date = Carbon::parse($date, self::TIMEZONE)->addDay()->toDateString();
        }

        return Carbon::createFromFormat('!Y-m-d H:i:s', $date.' '.substr((string) $assignment->occurrence->version->ends_local, 0, 8), self::TIMEZONE);
    }
}
