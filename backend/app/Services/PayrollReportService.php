<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\PontajReport;
use App\Models\PontajReportVersion;
use App\Models\RosterAssignment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class PayrollReportService
{
    private const TZ = 'Europe/Bucharest';

    public function read(string $month): array
    {
        $report = PontajReport::query()->whereDate('report_month', $month.'-01')->with('versions')->first();
        $snapshot = in_array($report?->status, [null, 'preparation', 'returned'], true)
            ? $this->snapshot($month)
            : ($report->versions->last()?->snapshot ?? $this->snapshot($month));

        return $this->serialize($report, $snapshot, $month);
    }

    public function submit(string $month, User $actor): array
    {
        abort_unless(Carbon::now(self::TZ)->toDateString() > Carbon::createFromFormat('!Y-m', $month, self::TZ)->endOfMonth()->toDateString(), 422, 'Pontajul poate fi trimis doar după încheierea lunii.');

        return DB::transaction(function () use ($month, $actor): array {
            $this->lockSourceMonth($month);
            $this->lockRoster($month);
            $report = $this->lockOrCreateReport($month, $actor);
            abort_if($report->status === 'submitted' || $report->status === 'approved', 409, 'Pontajul nu poate fi trimis în starea curentă.');
            $snapshot = $this->snapshot($month);
            $blockers = $snapshot['submission_blockers'];
            abort_if($blockers !== [], 422, 'Pontajul nu poate fi trimis: '.implode(' ', $blockers));
            $version = $report->current_version + 1;
            PontajReportVersion::query()->create([
                'pontaj_report_id' => $report->id,
                'version' => $version,
                'status' => $version === 1 ? 'submitted' : 'resubmitted',
                'snapshot' => $snapshot,
                'source_fingerprint' => $snapshot['source_fingerprint'],
                'submitted_by_user_id' => $actor->id,
                'submitted_at' => now(),
            ]);
            $report->fill(['status' => 'submitted', 'current_version' => $version, 'last_actor_user_id' => $actor->id])->save();

            return $this->serialize($report->fresh('versions'), $snapshot, $month);
        }, 3);
    }

    public function return(string $month, string $reason, User $actor): array
    {
        return DB::transaction(function () use ($month, $reason, $actor): array {
            $this->lockSourceMonth($month);
            $this->lockRoster($month);
            $report = PontajReport::query()->whereDate('report_month', $month.'-01')->lockForUpdate()->firstOrFail();
            abort_unless($report->status === 'submitted', 409, 'Doar un pontaj trimis poate fi returnat.');
            $version = $report->versions()->where('version', $report->current_version)->firstOrFail();
            DB::table('pontaj_report_returns')->insert([
                'pontaj_report_version_id' => $version->id, 'returned_by_user_id' => $actor->id,
                'returned_at' => now(), 'reason' => $reason, 'created_at' => now(),
            ]);
            $report->fill(['status' => 'returned', 'last_actor_user_id' => $actor->id])->save();

            return $this->serialize($report->fresh('versions'), $version->snapshot, $month);
        }, 3);
    }

    public function approve(string $month, User $actor): array
    {
        return DB::transaction(function () use ($month, $actor): array {
            $this->lockSourceMonth($month);
            $this->lockRoster($month);
            $report = PontajReport::query()->whereDate('report_month', $month.'-01')->lockForUpdate()->firstOrFail();
            abort_unless($report->status === 'submitted', 409, 'Doar un pontaj trimis poate fi aprobat.');
            $version = $report->versions()->where('version', $report->current_version)->firstOrFail();
            $current = $this->snapshot($month);
            abort_unless(hash_equals($version->source_fingerprint, $current['source_fingerprint']), 409, 'Sursele pontajului s-au modificat. Returnați pontajul cu un motiv înainte de corectare.');
            DB::table('pontaj_report_approvals')->insert([
                'pontaj_report_version_id' => $version->id, 'approved_by_user_id' => $actor->id,
                'approved_at' => now(), 'created_at' => now(),
            ]);
            $report->fill(['status' => 'approved', 'last_actor_user_id' => $actor->id])->save();

            return $this->serialize($report->fresh('versions'), $version->snapshot, $month);
        }, 3);
    }

    public function assertSourcesWritable(string $month): void
    {
        $this->lockSourceMonth($month);
        $status = PontajReport::query()->whereDate('report_month', $month.'-01')->lockForUpdate()->value('status');
        abort_if(in_array($status, ['submitted', 'approved'], true), 409, 'Sursele sunt blocate de Pontajul trimis sau aprobat.');
    }

    public function assertDateRangeWritable(string $start, string $end): void
    {
        $month = Carbon::parse($start, self::TZ)->startOfMonth();
        $lastMonth = Carbon::parse($end, self::TZ)->startOfMonth();
        while ($month->lte($lastMonth)) {
            $this->assertSourcesWritable($month->format('Y-m'));
            $month->addMonth();
        }
    }

    public function assertAttendanceWritable(Attendance $attendance): void
    {
        $this->assertSourcesWritable(Carbon::parse($attendance->scheduled_starts_at)->setTimezone(self::TZ)->format('Y-m'));
    }

    private function lockRoster(string $month): void
    {
        DB::table('monthly_rosters')->whereDate('roster_month', $month.'-01')->lockForUpdate()->first();
    }

    private function lockSourceMonth(string $month): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['p47-pontaj:'.$month]);
    }

    private function lockOrCreateReport(string $month, User $actor): PontajReport
    {
        DB::table('pontaj_reports')->insertOrIgnore(['report_month' => $month.'-01', 'status' => 'preparation', 'current_version' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return PontajReport::query()->whereDate('report_month', $month.'-01')->lockForUpdate()->firstOrFail();
    }

    private function snapshot(string $month): array
    {
        $first = Carbon::createFromFormat('!Y-m', $month, self::TZ)->startOfMonth()->toDateString();
        $last = Carbon::createFromFormat('!Y-m', $month, self::TZ)->endOfMonth()->toDateString();
        $roster = DB::table('monthly_rosters')->whereDate('roster_month', $first)->where('status', 'published')->first();
        $assignments = RosterAssignment::query()->where('monthly_roster_id', $roster?->id ?? -1)
            ->whereNotNull('employee_id')->with(['employee.user', 'employee.professionalRole', 'occurrence.version.definition', 'attendance'])
            ->orderBy('shift_occurrence_id')->orderBy('place_key')->get();
        $rows = [];
        $employeeRows = [];
        $blockers = [];
        $now = Carbon::now(self::TZ);
        foreach ($assignments as $assignment) {
            $date = $assignment->occurrence->roster_date->toDateString();
            $starts = Carbon::createFromFormat('!Y-m-d H:i:s', $date.' '.substr((string) $assignment->occurrence->version->starts_local, 0, 8), self::TZ);
            $endDate = $assignment->occurrence->version->ends_next_day ? $assignment->occurrence->roster_date->copy()->addDay()->toDateString() : $date;
            $ends = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate.' '.substr((string) $assignment->occurrence->version->ends_local, 0, 8), self::TZ);
            $attendance = $assignment->attendance;
            if ($attendance !== null && (int) $attendance->employee_id !== (int) $assignment->employee_id) {
                $attendance = null;
            }
            $classified = $this->absenceForAssignment((int) $assignment->id);
            $assignmentHistory = DB::table('roster_assignment_history')->where('monthly_roster_id', $assignment->monthly_roster_id)
                ->where('shift_occurrence_id', $assignment->shift_occurrence_id)->where('place_key', $assignment->place_key)->orderByDesc('id')->first();
            $absence = DB::table('attendance_absences')->where('roster_assignment_id', $assignment->id)->where('employee_id', $assignment->employee_id)->exists()
                || ($classified !== null && $classified['original_employee_id'] === (int) $assignment->employee_id);
            $ended = $ends->lte($now);
            $complete = $attendance !== null && $attendance->clocked_in_at !== null && $attendance->clocked_out_at !== null;
            $hasEstimate = $attendance !== null && ($attendance->clock_out_estimated || $attendance->clocked_in_provenance === 'estimated' || $attendance->clocked_out_provenance === 'estimated');
            $unverifiedEstimate = $hasEstimate && ! $attendance->verified;
            if ($ended && ! $complete && ! $absence) {
                $blockers[] = 'Există ture fără prezență completă sau absență clasificată.';
            }
            if ($ended && $unverifiedEstimate) {
                $blockers[] = 'Există ore estimate care nu au fost verificate.';
            }
            $duration = $complete ? max(0, $attendance->clocked_in_at->diffInMinutes($attendance->clocked_out_at, false)) : null;
            $row = [
                'employee' => ['id' => (int) $assignment->employee_id, 'name' => $assignment->employee->user->name, 'professional_role' => $assignment->employee->professionalRole->name],
                'assignment' => ['id' => (int) $assignment->id, 'roster_version' => (int) $roster->version, 'roster_date' => $date, 'shift' => $assignment->occurrence->version->definition->name, 'starts_at' => $starts->toIso8601String(), 'ends_at' => $ends->toIso8601String()],
                'attendance' => $attendance === null ? null : ['id' => (int) $attendance->id, 'version' => (int) $attendance->version, 'clocked_in_at' => $attendance->clocked_in_at?->setTimezone(self::TZ)->toIso8601String(), 'clocked_out_at' => $attendance->clocked_out_at?->setTimezone(self::TZ)->toIso8601String(), 'clocked_in_provenance' => $attendance->clocked_in_provenance, 'clocked_out_provenance' => $attendance->clocked_out_provenance, 'estimated' => (bool) ($attendance->clock_out_estimated || $attendance->clocked_in_provenance === 'estimated' || $attendance->clocked_out_provenance === 'estimated'), 'verified' => (bool) $attendance->verified],
                'classified_absence' => $classified,
                'effective_assignment' => ['assignment_id' => (int) $assignment->id, 'employee_id' => (int) $assignment->employee_id, 'assignment_history_id' => $assignmentHistory === null ? ($classified['assignment_history_id'] ?? null) : (int) $assignmentHistory->id],
                'planned_minutes' => $starts->diffInMinutes($ends), 'worked_minutes' => $complete ? $duration : null,
                'status' => $absence ? 'reported_absence' : (! $ended ? 'scheduled' : (! $complete ? 'incomplete' : ($unverifiedEstimate ? 'requires_verification' : 'complete'))),
            ];
            $rows[] = $row;
            $employeeRows[$assignment->employee_id][] = $row;
        }
        $leaveByEmployee = $this->classifiedDays($first, $last);
        $inputs = DB::table('roster_inputs')->whereBetween('roster_date', [$first, $last])->orderBy('employee_id')->orderBy('roster_date')->get(['employee_id', 'roster_date', 'mark'])->map(fn ($row): array => ['employee_id' => (int) $row->employee_id, 'date' => $row->roster_date, 'mark' => $row->mark])->all();
        $identities = Employee::query()->with(['user', 'professionalRole'])->whereNull('removed_at')->orderBy('id')->get();
        $identitySource = $identities->map(fn (Employee $employee): array => [
            'employee_id' => (int) $employee->id, 'name' => $employee->user->name, 'professional_role' => $employee->professionalRole->name,
            'premium_eligible' => (bool) $employee->shift_premium_eligible, 'employee_updated_at' => $employee->updated_at?->toIso8601String(),
            'user_updated_at' => $employee->user->updated_at?->toIso8601String(),
        ])->all();
        $currentIds = array_map(fn (array $row): int => (int) $row['assignment']['id'], $rows);
        $monthStart = Carbon::createFromFormat('!Y-m', $month, self::TZ)->startOfMonth()->utc();
        $monthEnd = Carbon::createFromFormat('!Y-m', $month, self::TZ)->endOfMonth()->utc();
        $historicalAttendance = Attendance::query()->with('employee.user')->whereBetween('scheduled_starts_at', [$monthStart, $monthEnd])
            ->whereNotIn('roster_assignment_id', $currentIds === [] ? [0] : $currentIds)->orderBy('scheduled_starts_at')->orderBy('id')->get()->map(fn (Attendance $attendance): array => [
                'employee_id' => (int) $attendance->employee_id, 'attendance_id' => (int) $attendance->id, 'attendance_version' => (int) $attendance->version,
                'assignment_id' => (int) $attendance->roster_assignment_id, 'assignment_snapshot' => $attendance->assignment_snapshot,
                'scheduled_starts_at' => $attendance->scheduled_starts_at->toIso8601String(), 'scheduled_ends_at' => $attendance->scheduled_ends_at->toIso8601String(),
                'clocked_in_at' => $attendance->clocked_in_at?->toIso8601String(), 'clocked_out_at' => $attendance->clocked_out_at?->toIso8601String(),
                'clock_out_estimated' => (bool) $attendance->clock_out_estimated, 'clocked_in_provenance' => $attendance->clocked_in_provenance, 'clocked_out_provenance' => $attendance->clocked_out_provenance, 'verified' => (bool) $attendance->verified,
            ])->all();
        $source = [
            'roster' => $roster ? ['id' => (int) $roster->id, 'version' => (int) $roster->version, 'updated_at' => $roster->updated_at] : null,
            'rows' => $rows,
            'classified_days' => $leaveByEmployee,
            'roster_inputs' => $inputs,
            'historical_attendance' => $historicalAttendance,
            'employee_identities' => $identitySource,
        ];
        $summaries = [];
        foreach ($identities as $identity) {
            $employeeId = (int) $identity->id;
            $employeeAssignments = $employeeRows[$employeeId] ?? [];
            $planned = array_sum(array_column($employeeAssignments, 'planned_minutes'));
            $worked = array_sum(array_map(fn (array $row): int => (int) ($row['worked_minutes'] ?? 0), $employeeAssignments));
            $unresolved = count(array_filter($employeeAssignments, fn (array $row): bool => $row['status'] === 'incomplete'));
            $daily = $leaveByEmployee[$employeeId] ?? [];
            $coDates = array_fill_keys(array_map(fn (array $day): string => $day['date'], array_filter($daily, fn (array $day): bool => $day['classification'] === 'CO')), true);
            foreach ($inputs as $input) {
                if ($input['employee_id'] === (int) $employeeId && $input['mark'] === 'C') {
                    $coDates[$input['date']] = true;
                }
            }
            $morning = $afternoonMinutes = $afternoon = $night = 0;
            foreach ($employeeAssignments as $row) {
                $hour = (int) substr($row['assignment']['starts_at'], 11, 2);
                $durationMinutes = $row['planned_minutes'];
                if ($durationMinutes >= 690 && $durationMinutes <= 750) {
                    if ($hour >= 5 && $hour < 12) {
                        $morning++;
                    } else {
                        $night++;
                    }
                    $afternoonMinutes += 240;
                } elseif ($hour >= 5 && $hour < 12) {
                    $morning++;
                } elseif ($hour >= 12 && $hour < 21) {
                    $afternoonMinutes += 480;
                    $afternoon++;
                } else {
                    $night++;
                }
            }
            $threshold = count($coDates) >= 5 ? 4 : 5;
            $employee = ['id' => $employeeId, 'name' => $identity->user->name, 'professional_role' => $identity->professionalRole->name];
            $summaries[] = [
                'employee' => $employee, 'planned_minutes' => $planned, 'worked_minutes' => $worked, 'difference_minutes' => $unresolved > 0 ? null : $worked - $planned,
                'incomplete_count' => $unresolved, 'estimated_minutes' => array_sum(array_map(fn (array $row): int => ($row['attendance']['estimated'] ?? false) ? (int) ($row['worked_minutes'] ?? 0) : 0, $employeeAssignments)),
                'shift_counts' => ['morning' => $morning, 'afternoon' => $afternoon, 'night' => $night],
                'leave_hours' => ['CO' => count($coDates) * 8, 'CM' => count(array_unique(array_map(fn (array $day): string => $day['date'], array_filter($daily, fn (array $day): bool => $day['classification'] === 'CM')))) * 8],
                'absence_days' => ['E' => count(array_unique(array_map(fn (array $day): string => $day['date'], array_filter($daily, fn (array $day): bool => $day['classification'] === 'E')))), 'Ab.' => count(array_unique(array_map(fn (array $day): string => $day['date'], array_filter($daily, fn (array $day): bool => $day['classification'] === 'Ab.'))))],
                'premium_eligible' => (bool) $identity->shift_premium_eligible && $morning >= $threshold && $afternoonMinutes >= $threshold * 480 && $night >= $threshold,
            ];
        }
        usort($summaries, fn (array $a, array $b): int => strcoll($a['employee']['name'], $b['employee']['name']));
        $blockers = array_values(array_unique($blockers));
        $sourceFingerprint = hash('sha256', json_encode($source, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ['month' => $month, 'rows' => $rows, 'summary' => $summaries, 'submission_blockers' => $blockers, 'source_fingerprint' => $sourceFingerprint, 'sources' => $source];
    }

    private function classifiedDays(string $first, string $last): array
    {
        $rows = DB::table('classified_absence_days as cad')->join('classified_absences as ca', 'ca.id', '=', 'cad.classified_absence_id')
            ->whereBetween('cad.absence_date', [$first, $last])->where('cad.status', 'active')->where('ca.status', 'active')
            ->orderBy('ca.employee_id')->orderBy('cad.absence_date')->get(['ca.id', 'ca.employee_id', 'cad.absence_date', 'cad.classification', 'cad.version', 'ca.version as absence_version']);
        $result = [];
        foreach ($rows as $row) {
            $result[$row->employee_id][] = ['id' => (int) $row->id, 'date' => $row->absence_date, 'classification' => $row->classification, 'day_version' => (int) $row->version, 'absence_version' => (int) $row->absence_version];
        }

        return $result;
    }

    private function absenceForAssignment(int $assignmentId): ?array
    {
        $row = DB::table('classified_absence_assignments as caa')->join('classified_absences as ca', 'ca.id', '=', 'caa.classified_absence_id')->join('classified_absence_days as cad', 'cad.id', '=', 'caa.classified_absence_day_id')->where('caa.roster_assignment_id', $assignmentId)->where('ca.status', 'active')->where('cad.status', 'active')->first(['ca.id', 'ca.version as absence_version', 'cad.version as day_version', 'cad.classification', 'caa.original_employee_id', 'caa.version as assignment_version', 'caa.assignment_history_id']);

        return $row === null ? null : ['id' => (int) $row->id, 'version' => (int) $row->absence_version, 'day_version' => (int) $row->day_version, 'classification' => $row->classification, 'original_employee_id' => (int) $row->original_employee_id, 'assignment_version' => (int) $row->assignment_version, 'assignment_history_id' => $row->assignment_history_id === null ? null : (int) $row->assignment_history_id];
    }

    private function serialize(?PontajReport $report, array $snapshot, string $month): array
    {
        $versions = $report?->versions->map(function (PontajReportVersion $version): array {
            $approval = DB::table('pontaj_report_approvals')->where('pontaj_report_version_id', $version->id)->first();

            return [
                'id' => (int) $version->id,
                'version' => (int) $version->version,
                'status' => $version->status,
                'snapshot' => $version->snapshot,
                'submitted_by_user_id' => (int) $version->submitted_by_user_id,
                'submitted_at' => $version->submitted_at?->toIso8601String(),
                'returns' => DB::table('pontaj_report_returns')->where('pontaj_report_version_id', $version->id)->orderBy('id')->get()->map(fn ($item): array => [
                    'reason' => $item->reason, 'returned_by_user_id' => (int) $item->returned_by_user_id,
                    'returned_at' => Carbon::parse($item->returned_at)->toIso8601String(),
                ])->all(),
                'approved_by_user_id' => $approval === null ? null : (int) $approval->approved_by_user_id,
                'approved_at' => $approval === null ? null : Carbon::parse($approval->approved_at)->toIso8601String(),
            ];
        })->all() ?? [];

        return ['month' => $month, 'status' => $report?->status ?? 'preparation', 'current_version' => (int) ($report?->current_version ?? 0), 'versions' => $versions, 'snapshot' => $snapshot];
    }
}
