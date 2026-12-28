<?php

namespace App\Services;

use App\Models\AttendanceAbsence;
use App\Models\ClassifiedAbsence;
use App\Models\ClassifiedAbsenceAssignment;
use App\Models\ClassifiedAbsenceDay;
use App\Models\EmergencyReplacementChain;
use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\RosterAssignment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ClassifiedAbsenceService
{
    private const TZ = 'Europe/Bucharest';

    private const CLASSES = ['CO', 'CM', 'E', 'Ab.'];

    public function preview(int $employeeId, string $start, string $end): array
    {
        $employee = Employee::query()->with('user')->findOrFail($employeeId);
        $assignments = $this->affectedAssignments($employeeId, $start, $end);

        return [
            'employee' => ['id' => (int) $employee->id, 'name' => $employee->user->name],
            'start_date' => $start,
            'end_date' => $end,
            'preview_version' => $this->previewVersion($employeeId, $start, $end, $assignments),
            'affected_assignments' => $assignments->map(fn (array $row): array => array_intersect_key($row, array_flip(['assignment_id', 'monthly_roster_id', 'roster_version', 'occurrence_id', 'place_id', 'roster_date', 'starts_at', 'ends_at', 'original_employee_id'])))->all(),
        ];
    }

    public function create(array $data, User $actor): ClassifiedAbsence
    {
        return DB::transaction(function () use ($data, $actor): ClassifiedAbsence {
            app(PayrollReportService::class)->assertDateRangeWritable($data['start_date'], $data['end_date']);
            Employee::query()->whereKey($data['employee_id'])->lockForUpdate()->firstOrFail();
            $assignments = $this->affectedAssignments((int) $data['employee_id'], $data['start_date'], $data['end_date'], true);
            abort_unless(hash_equals($this->previewVersion((int) $data['employee_id'], $data['start_date'], $data['end_date'], $assignments), $data['preview_version']), 409, 'Previzualizarea absenței nu mai este actuală. Reîncărcați datele.');
            $this->assertNoOverlap((int) $data['employee_id'], $data['start_date'], $data['end_date']);
            $absence = ClassifiedAbsence::query()->create(['employee_id' => $data['employee_id'], 'version' => 1, 'recorded_by_user_id' => $actor->id, 'status' => 'active']);
            $daysByDate = [];
            for ($date = Carbon::parse($data['start_date'], self::TZ); $date->lte(Carbon::parse($data['end_date'], self::TZ)); $date->addDay()) {
                $daysByDate[$date->toDateString()] = ClassifiedAbsenceDay::query()->create(['classified_absence_id' => $absence->id, 'absence_date' => $date->toDateString(), 'classification' => $data['classification'], 'version' => 1, 'status' => 'active']);
            }
            $this->recordAssignments($absence, $assignments, $daysByDate, $actor);
            $this->history($absence, $actor, 'created', ['classification' => $data['classification'], 'start_date' => $data['start_date'], 'end_date' => $data['end_date']]);

            return $absence->load(['days', 'assignments']);
        }, 3);
    }

    public function edit(ClassifiedAbsence $absence, array $data, User $actor): array
    {
        return $this->mutate($absence, $data, $actor, false);
    }

    public function cancel(ClassifiedAbsence $absence, array $data, User $actor): array
    {
        return $this->mutate($absence, $data, $actor, true);
    }

    public function legacyReport(int $assignmentId, User $actor): AttendanceAbsence
    {
        return DB::transaction(function () use ($assignmentId, $actor): AttendanceAbsence {
            $existingLegacy = AttendanceAbsence::query()->where('roster_assignment_id', $assignmentId)->first();
            if ($existingLegacy?->classified_absence_id !== null) {
                $classification = ClassifiedAbsenceDay::query()->whereKey($existingLegacy->classified_absence_day_id)->value('classification');
                abort_unless($classification === 'Ab.', 409, 'Tura are deja o clasificare de absență diferită.');

                return $existingLegacy;
            }
            $assignment = RosterAssignment::query()->with(['roster', 'employee.user', 'employee.professionalRole', 'occurrence.version.definition'])->findOrFail($assignmentId);
            $employeeId = $existingLegacy?->employee_id ?? $assignment->employee_id;
            abort_unless($assignment->roster?->status === 'published' && $assignment->occurrence?->status === 'published' && $employeeId !== null, 422, 'Absența poate fi raportată doar pentru o tură publicată și atribuită.');
            $employee = Employee::query()->with(['user', 'professionalRole'])->findOrFail($employeeId);
            $assignment->setAttribute('employee_id', $employeeId);
            $assignment->setRelation('employee', $employee);
            $date = $assignment->occurrence->roster_date->toDateString();
            app(PayrollReportService::class)->assertDateRangeWritable($date, $date);
            Employee::query()->whereKey($employeeId)->lockForUpdate()->firstOrFail();
            $this->assertNoOverlap((int) $employeeId, $date, $date);
            $absence = ClassifiedAbsence::query()->create(['employee_id' => $assignment->employee_id, 'version' => 1, 'recorded_by_user_id' => $actor->id, 'status' => 'active']);
            $day = ClassifiedAbsenceDay::query()->create(['classified_absence_id' => $absence->id, 'absence_date' => $date, 'classification' => 'Ab.', 'version' => 1, 'status' => 'active']);
            $assignments = collect([$this->assignmentRow($assignment, true)]);
            $this->recordAssignments($absence, $assignments, [$date => $day], $actor);
            $linked = AttendanceAbsence::query()->firstOrCreate(['roster_assignment_id' => $assignment->id], [
                'employee_id' => $employeeId, 'monthly_roster_id' => $assignment->monthly_roster_id, 'roster_version' => $assignment->roster->version,
                'shift_occurrence_id' => $assignment->shift_occurrence_id, 'place_key' => $assignment->place_key, 'reported_by_user_id' => $actor->id,
                'reported_at' => Carbon::now(self::TZ), 'assignment_snapshot' => $assignments->first()['snapshot'],
            ]);
            $linked->forceFill(['classified_absence_id' => $absence->id, 'classified_absence_day_id' => $day->id])->save();
            $this->history($absence, $actor, 'created', ['classification' => 'Ab.', 'assignment_id' => $assignment->id, 'legacy' => true]);

            return $linked;
        }, 3);
    }

    public function month(?string $month, User $user): array
    {
        $first = $month === null ? null : $month.'-01';
        $last = $first === null ? null : Carbon::parse($first, self::TZ)->endOfMonth()->toDateString();
        $employeeId = $user->application_role === 'employee' ? $user->employee?->id : null;
        $groups = ClassifiedAbsence::query()->with(['days' => fn ($q) => $q->when($first !== null, fn ($query) => $query->whereBetween('absence_date', [$first, $last]), fn ($query) => $query->where('status', 'active')), 'assignments'])
            ->whereHas('days', fn ($q) => $q->where('status', 'active')->when($first !== null, fn ($query) => $query->whereBetween('absence_date', [$first, $last])))
            ->when($employeeId !== null, fn ($q) => $q->where('employee_id', $employeeId))->orderBy('id')->get();

        return $groups->map(fn (ClassifiedAbsence $absence): array => $this->serialize($absence, $first, $last))->all();
    }

    public function replacementDecision(ClassifiedAbsence $absence, ClassifiedAbsenceAssignment $assignment, array $data, User $actor): array
    {
        return DB::transaction(function () use ($absence, $assignment, $data, $actor): array {
            abort_unless((int) $assignment->classified_absence_id === (int) $absence->id, 404);
            $date = $assignment->roster_date->toDateString();
            app(PayrollReportService::class)->assertDateRangeWritable($date, $date);
            $absence = ClassifiedAbsence::query()->whereKey($absence->id)->lockForUpdate()->firstOrFail();
            abort_unless($absence->status === 'active' && (int) $absence->version === (int) $data['expected_version'], 409, 'Absența s-a modificat. Reîncărcați datele.');
            $assignment = ClassifiedAbsenceAssignment::query()->whereKey($assignment->id)->where('classified_absence_id', $absence->id)->lockForUpdate()->firstOrFail();
            abort_if($assignment->effective_employee_id !== null, 409, 'Tura are deja un înlocuitor aprobat.');
            abort_unless(ClassifiedAbsenceDay::query()->whereKey($assignment->classified_absence_day_id)->where('status', 'active')->exists(), 409, 'Ziua absenței nu mai este activă.');
            $activeSearch = EmergencyReplacementChain::query()->where('classified_absence_assignment_id', $assignment->id)->whereIn('status', ['offered', 'awaiting_head_nurse'])->exists();
            abort_if($data['decision'] === 'not_needed' && $activeSearch, 409, 'Încheiați căutarea activă înainte de a schimba decizia.');
            $notNeeded = $data['decision'] === 'not_needed';
            if ((bool) $assignment->replacement_not_needed === $notNeeded) {
                return $this->serialize($absence->load(['days', 'assignments']), null, null, true);
            }
            $previous = (bool) $assignment->replacement_not_needed;
            $assignment->forceFill([
                'replacement_not_needed' => $notNeeded,
                'replacement_decided_by_user_id' => $notNeeded ? $actor->id : null,
                'replacement_decided_at' => $notNeeded ? Carbon::now(self::TZ) : null,
                'version' => $assignment->version + 1,
            ])->save();
            $absence->forceFill(['version' => $absence->version + 1])->save();
            $this->history($absence, $actor, 'replacement_decision', [
                'absence_assignment_id' => (int) $assignment->id,
                'assignment_id' => (int) $assignment->roster_assignment_id,
                'from' => $previous ? 'not_needed' : 'search',
                'to' => $notNeeded ? 'not_needed' : 'search',
            ]);

            return $this->serialize($absence->fresh()->load(['days', 'assignments']), null, null, true);
        }, 3);
    }

    public function show(ClassifiedAbsence $absence, ?int $employeeId): array
    {
        abort_if($employeeId !== null && (int) $absence->employee_id !== $employeeId, 403);

        return $this->serialize($absence->load(['days', 'assignments']), null, null, true);
    }

    public function activeOn(int $employeeId, string $date): ?array
    {
        $row = DB::table('classified_absence_days')->join('classified_absences', 'classified_absences.id', '=', 'classified_absence_days.classified_absence_id')
            ->where('classified_absences.employee_id', $employeeId)->where('classified_absences.status', 'active')->where('classified_absence_days.status', 'active')->whereDate('absence_date', $date)->first();

        return $row === null ? null : ['id' => (int) $row->classified_absence_id, 'day_id' => (int) $row->id, 'classification' => $row->classification];
    }

    public function planningOverlay(string $start, string $end, ?int $employeeId = null): array
    {
        return DB::table('classified_absence_days as cad')->join('classified_absences as ca', 'ca.id', '=', 'cad.classified_absence_id')
            ->where('ca.status', 'active')->where('cad.status', 'active')->whereBetween('cad.absence_date', [$start, $end])
            ->when($employeeId !== null, fn ($query) => $query->where('ca.employee_id', $employeeId))
            ->orderBy('cad.absence_date')->orderBy('ca.employee_id')->get(['ca.id', 'ca.employee_id', 'ca.version', 'cad.id as day_id', 'cad.absence_date', 'cad.classification', 'cad.version as day_version'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'employee_id' => (int) $row->employee_id, 'date' => Carbon::parse($row->absence_date)->toDateString(), 'classification' => $row->classification, 'version' => (int) $row->version, 'day_id' => (int) $row->day_id, 'day_version' => (int) $row->day_version])->all();
    }

    private function mutate(ClassifiedAbsence $absence, array $data, User $actor, bool $cancel): array
    {
        return DB::transaction(function () use ($absence, $data, $actor, $cancel): array {
            $activeDates = $absence->days()->where('status', 'active')->pluck('absence_date')->map(fn ($date): string => Carbon::parse($date)->toDateString())->all();
            $requestedDates = array_merge($activeDates, array_column($data['changes'] ?? [], 'date'), $data['remove_dates'] ?? [], $data['dates'] ?? []);
            foreach (array_values(array_unique($requestedDates)) as $date) {
                app(PayrollReportService::class)->assertDateRangeWritable($date, $date);
            }
            Employee::query()->whereKey($absence->employee_id)->lockForUpdate()->firstOrFail();
            $absence = ClassifiedAbsence::query()->whereKey($absence->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $absence->version === (int) $data['expected_version'], 409, 'Absența a fost modificată. Reîncărcați datele.');
            $changes = [];
            $requested = $cancel ? ($data['dates'] ?? $absence->days()->where('status', 'active')->pluck('absence_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->all()) : array_merge(array_column($data['changes'] ?? [], 'date'), $data['remove_dates'] ?? []);
            $protected = DB::table('emergency_replacement_chains as chain')
                ->join('classified_absence_assignments as absence_assignment', 'absence_assignment.id', '=', 'chain.classified_absence_assignment_id')
                ->where('chain.classified_absence_id', $absence->id)->distinct()->orderBy('absence_assignment.roster_date')
                ->pluck('absence_assignment.roster_date')->map(fn ($date): string => Carbon::parse($date)->toDateString())->all();
            $remove = $cancel ? ($data['dates'] ?? $requested) : ($data['remove_dates'] ?? []);
            foreach ($remove as $date) {
                if (in_array($date, $protected, true)) {
                    continue;
                }
                $day = $absence->days()->whereDate('absence_date', $date)->where('status', 'active')->lockForUpdate()->first();
                if ($day !== null) {
                    $day->forceFill(['status' => 'cancelled', 'version' => $day->version + 1])->save();
                    $this->unassignDate($absence, $date);
                    $changes[] = ['date' => $date, 'action' => 'cancelled'];
                }
            }
            if (! $cancel) {
                foreach ($data['changes'] ?? [] as $change) {
                    if (in_array($change['date'], $protected, true)) {
                        continue;
                    }
                    $this->assertNoOverlap((int) $absence->employee_id, $change['date'], $change['date'], (int) $absence->id);
                    $day = $absence->days()->whereDate('absence_date', $change['date'])->first();
                    if ($day === null) {
                        $day = $absence->days()->create(['absence_date' => $change['date'], 'classification' => $change['classification'], 'version' => 1, 'status' => 'active']);
                        $rows = $this->affectedAssignments((int) $absence->employee_id, $change['date'], $change['date'], true);
                        $this->recordAssignments($absence, $rows, [$change['date'] => $day], $actor);
                    } else {
                        $day->forceFill(['classification' => $change['classification'], 'status' => 'active', 'version' => $day->version + 1])->save();
                    }
                    $changes[] = ['date' => $change['date'], 'classification' => $change['classification'], 'action' => 'changed'];
                }
            }
            if ($changes === [] && $protected === []) {
                abort(422, 'Nicio dată neprotejată nu a fost modificată.');
            }
            if ($changes === []) {
                return $this->serialize($absence->load(['days', 'assignments']), null, null, true) + ['protected_dates' => $protected, 'changed_dates' => [], 'cancelled_dates' => []];
            }
            $absence->forceFill(['version' => $absence->version + 1])->save();
            $absence->forceFill(['status' => $absence->days()->where('status', 'active')->exists() ? 'active' : 'cancelled'])->save();
            $this->history($absence, $actor, $cancel ? 'cancelled' : 'edited', $changes);

            return $this->serialize($absence->load(['days', 'assignments']), null, null, true) + [
                'protected_dates' => $protected,
                'changed_dates' => $cancel ? [] : array_values(array_map(fn ($c) => $c['date'], array_filter($changes, fn ($c) => $c['action'] === 'changed'))),
                'cancelled_dates' => array_values(array_map(fn ($c) => $c['date'], array_filter($changes, fn ($c) => $c['action'] === 'cancelled'))),
            ];
        }, 3);
    }

    private function recordAssignments(ClassifiedAbsence $absence, $assignments, array $daysByDate, User $actor): void
    {
        foreach ($assignments as $row) {
            $assignment = RosterAssignment::query()->whereKey($row['assignment_id'])->lockForUpdate()->firstOrFail();
            $roster = MonthlyRoster::query()->whereKey($assignment->monthly_roster_id)->lockForUpdate()->firstOrFail();
            $day = $daysByDate[$row['roster_date']];
            $historyId = DB::table('roster_assignment_history')->insertGetId([
                'monthly_roster_id' => $roster->id, 'shift_occurrence_id' => $assignment->shift_occurrence_id, 'place_key' => $assignment->place_key,
                'previous_employee_id' => $row['original_employee_id'], 'current_employee_id' => null, 'changed_by_user_id' => $actor->id,
                'source' => 'absence', 'reason' => 'Absență clasificată', 'created_at' => now(),
            ]);
            $assignment->forceFill(['employee_id' => null, 'source' => 'generated'])->save();
            $roster->increment('version');
            $record = ClassifiedAbsenceAssignment::query()->create([
                'classified_absence_id' => $absence->id, 'classified_absence_day_id' => $day->id,
                'roster_assignment_id' => $assignment->id, 'monthly_roster_id' => $roster->id, 'roster_version' => $roster->version,
                'shift_occurrence_id' => $assignment->shift_occurrence_id, 'place_key' => $assignment->place_key, 'roster_date' => $row['roster_date'],
                'original_employee_id' => $row['original_employee_id'], 'effective_employee_id' => null, 'assignment_history_id' => $historyId,
                'version' => 1, 'assignment_snapshot' => $row['snapshot'],
            ]);
            AttendanceAbsence::query()->where('roster_assignment_id', $assignment->id)->update(['classified_absence_id' => $absence->id, 'classified_absence_day_id' => $day->id]);
            $record->save();
        }
    }

    private function unassignDate(ClassifiedAbsence $absence, string $date): void
    {
        $links = ClassifiedAbsenceAssignment::query()->where('classified_absence_id', $absence->id)->whereDate('roster_date', $date)->get();
        foreach ($links as $link) {
            $link->forceFill(['effective_employee_id' => null, 'version' => $link->version + 1])->save();
            AttendanceAbsence::query()->where('roster_assignment_id', $link->roster_assignment_id)->update(['classified_absence_id' => $absence->id, 'classified_absence_day_id' => $link->classified_absence_day_id]);
        }
    }

    private function affectedAssignments(int $employeeId, string $start, string $end, bool $lock = false)
    {
        $query = RosterAssignment::query()->with(['roster', 'occurrence.version.definition', 'employee.user', 'employee.professionalRole'])
            ->where('employee_id', $employeeId)->whereHas('roster', fn ($q) => $q->where('status', 'published'))
            ->whereHas('occurrence', fn ($q) => $q->where('status', 'published')->whereBetween('roster_date', [$start, $end]))
            ->orderBy('monthly_roster_id')->orderBy('id');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->map(fn (RosterAssignment $assignment): array => $this->assignmentRow($assignment));
    }

    private function assignmentRow(RosterAssignment $assignment, bool $alreadyLoaded = false): array
    {
        $date = $assignment->occurrence->roster_date->toDateString();
        $starts = Carbon::createFromFormat('!Y-m-d H:i:s', $date.' '.substr((string) $assignment->occurrence->version->starts_local, 0, 8), self::TZ);
        $endDate = $assignment->occurrence->version->ends_next_day ? $assignment->occurrence->roster_date->copy()->addDay()->toDateString() : $date;
        $ends = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate.' '.substr((string) $assignment->occurrence->version->ends_local, 0, 8), self::TZ);
        $snapshot = ['employee_id' => (int) $assignment->employee_id, 'employee_name' => $assignment->employee->user->name, 'professional_role' => $assignment->employee->professionalRole->name, 'roster_assignment_id' => (int) $assignment->id, 'monthly_roster_id' => (int) $assignment->monthly_roster_id, 'roster_version' => (int) $assignment->roster->version, 'shift_occurrence_id' => (int) $assignment->shift_occurrence_id, 'place_key' => $assignment->place_key, 'roster_date' => $date, 'shift_version_id' => (int) $assignment->occurrence->shift_definition_version_id, 'shift' => $assignment->occurrence->version->definition->name, 'starts_local' => (string) $assignment->occurrence->version->starts_local, 'ends_local' => (string) $assignment->occurrence->version->ends_local, 'ends_next_day' => (bool) $assignment->occurrence->version->ends_next_day];

        return ['assignment_id' => (int) $assignment->id, 'monthly_roster_id' => (int) $assignment->monthly_roster_id, 'roster_version' => (int) $assignment->roster->version, 'occurrence_id' => (int) $assignment->shift_occurrence_id, 'place_id' => $assignment->place_key, 'roster_date' => $date, 'starts_at' => $starts->toIso8601String(), 'ends_at' => $ends->toIso8601String(), 'original_employee_id' => (int) $assignment->employee_id, 'snapshot' => $snapshot];
    }

    private function previewVersion(int $employeeId, string $start, string $end, $rows): string
    {
        return hash('sha256', json_encode([$employeeId, $start, $end, $rows->map(fn (array $r) => [$r['assignment_id'], $r['roster_version']])->all()], JSON_THROW_ON_ERROR));
    }

    private function assertNoOverlap(int $employeeId, string $start, string $end, ?int $except = null): void
    {
        $overlap = DB::table('classified_absence_days')->join('classified_absences', 'classified_absences.id', '=', 'classified_absence_days.classified_absence_id')
            ->where('classified_absences.employee_id', $employeeId)->where('classified_absences.status', 'active')->where('classified_absence_days.status', 'active')
            ->whereBetween('absence_date', [$start, $end])->when($except !== null, fn ($q) => $q->where('classified_absences.id', '!=', $except))->exists();
        abort_if($overlap, 409, 'Există deja o absență clasificată activă pentru cel puțin una dintre date.');
    }

    private function history(ClassifiedAbsence $absence, User $actor, string $action, array $changes): void
    {
        DB::table('classified_absence_history')->insert(['classified_absence_id' => $absence->id, 'actor_user_id' => $actor->id, 'action' => $action, 'changes' => json_encode($changes, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    private function serialize(ClassifiedAbsence $absence, ?string $first, ?string $last, bool $includeCancelled = false): array
    {
        $days = $absence->days->filter(fn (ClassifiedAbsenceDay $d): bool => ($includeCancelled || $d->status === 'active') && ($first === null || ($d->absence_date->toDateString() >= $first && $d->absence_date->toDateString() <= $last)))->sortBy('absence_date')->values();
        $dayIds = $days->pluck('id')->all();
        $allDates = $absence->days->sortBy('absence_date')->values();
        $classes = $allDates->pluck('classification')->unique()->values();
        $assignments = $absence->assignments->filter(fn (ClassifiedAbsenceAssignment $a): bool => in_array((int) $a->classified_absence_day_id, $dayIds, true))->values();
        $rosterVersions = $assignments->mapWithKeys(fn (ClassifiedAbsenceAssignment $a): array => [(string) $a->monthly_roster_id => (int) $a->roster_version])->all();

        return ['id' => (int) $absence->id, 'version' => (int) $absence->version, 'employee_id' => (int) $absence->employee_id, 'classification' => $classes->count() === 1 ? $classes->first() : null, 'start_date' => $allDates->first()?->absence_date->toDateString(), 'end_date' => $allDates->last()?->absence_date->toDateString(), 'status' => $absence->status, 'days' => $days->map(fn (ClassifiedAbsenceDay $day): array => ['id' => (int) $day->id, 'date' => $day->absence_date->toDateString(), 'classification' => $day->classification, 'version' => (int) $day->version, 'status' => $day->status])->all(), 'recorded_by_user_id' => (int) $absence->recorded_by_user_id, 'recorded_at' => $absence->created_at?->toIso8601String(), 'updated_at' => $absence->updated_at?->toIso8601String(), 'assignments' => $assignments->map(fn (ClassifiedAbsenceAssignment $a): array => ['absence_assignment_id' => (int) $a->id, 'assignment_id' => (int) $a->roster_assignment_id, 'monthly_roster_id' => (int) $a->monthly_roster_id, 'roster_version' => (int) $a->roster_version, 'occurrence_id' => (int) $a->shift_occurrence_id, 'place_id' => $a->place_key, 'roster_date' => $a->roster_date->toDateString(), 'original_employee_id' => (int) $a->original_employee_id, 'effective_employee_id' => $a->effective_employee_id === null ? null : (int) $a->effective_employee_id, 'assignment_history_id' => $a->assignment_history_id === null ? null : (int) $a->assignment_history_id, 'replacement_not_needed' => (bool) $a->replacement_not_needed, 'replacement_decided_by_user_id' => $a->replacement_decided_by_user_id === null ? null : (int) $a->replacement_decided_by_user_id, 'replacement_decided_at' => $a->replacement_decided_at?->toIso8601String(), 'version' => (int) $a->version])->all(), 'roster_versions' => $rosterVersions];
    }
}
