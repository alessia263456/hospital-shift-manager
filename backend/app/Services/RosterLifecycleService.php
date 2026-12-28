<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\RosterAssignment;
use App\Models\RosterGenerationRun;
use App\Models\ShiftOccurrence;
use App\Models\ShiftOccurrencePlace;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class RosterLifecycleService
{
    public function __construct(
        private readonly RosterCutoff $cutoff,
        private readonly RosterSnapshotBuilder $snapshots,
        private readonly RosterOptimizationService $optimization,
        private readonly WholeRosterValidator $validator,
        private readonly ScheduledHourAllocator $hourAllocator,
    ) {}

    /** @return array<string, mixed> */
    public function read(string $month): array
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->with(['runs' => fn ($q) => $q->orderByDesc('run_number'), 'assignments'])->first();
        if ($roster === null) {
            return ['month' => $month, 'status' => 'empty', 'stale' => false, 'generation_result_cleared' => false, 'version' => 0, 'assignments' => [], 'classified_absences' => $this->classifiedAbsencesForMonth($month), 'review_employees' => [], 'vacancies' => [], 'monthly_scheduled_hours' => (object) [], 'vacancies_fingerprint' => null, 'warnings_fingerprint' => null, 'findings' => $this->emptyFindings(), 'provenance' => null, 'source_provenance' => null, 'context_complete' => false];
        }
        $run = $roster->generation_result_cleared ? null : $roster->runs->first();
        $provenance = $run?->provenance ?? ($run === null ? $roster->source_provenance : [
            'run_number' => (int) $run->run_number,
            'created_at' => $run->created_at?->toIso8601String() ?? now()->toIso8601String(),
            'created_by_user_id' => (int) $run->created_by_user_id,
            'input_fingerprint' => (string) $run->input_fingerprint,
            'solver_identity' => (string) $run->solver_identity,
            'solver_status' => (string) $run->solver_status,
            'optimality_proven' => (bool) $run->optimality_proven,
            'elapsed_ms' => (int) $run->elapsed_ms,
        ]);
        $snapshot = $this->snapshotWithAssignments($month, $roster);
        $validation = $this->validator->validate($snapshot);
        $premiumAttainment = $this->premiumAttainment($snapshot, $month);
        $beforeGeneration = $roster->status === 'empty' || ($roster->runs->isEmpty() && $roster->source_provenance === null);
        $vacancies = $beforeGeneration ? [] : $this->decorateVacancies($roster, $validation->shortages);
        $findings = $this->serializeFindings($validation);
        if ($beforeGeneration) {
            $findings['shortages'] = [];
        }
        $findings['audit_events'] = $roster->findings['audit_events'] ?? [];
        $hours = $this->scheduledHoursForMonth($roster, $month);
        $roster->loadMissing(['assignments.employee.user', 'assignments.employee.professionalRole', 'assignments.occurrence.version']);
        $classifiedByAssignment = DB::table('classified_absence_assignments')->join('classified_absences', 'classified_absences.id', '=', 'classified_absence_assignments.classified_absence_id')
            ->join('classified_absence_days', 'classified_absence_days.id', '=', 'classified_absence_assignments.classified_absence_day_id')
            ->whereIn('classified_absence_assignments.roster_assignment_id', $roster->assignments->pluck('id'))
            ->where('classified_absences.status', 'active')->where('classified_absence_days.status', 'active')
            ->get(['classified_absence_assignments.*', 'classified_absences.version as absence_version', 'classified_absence_days.version as day_version', 'classified_absence_days.classification'])
            ->keyBy('roster_assignment_id');
        $now = Carbon::now('Europe/Bucharest');
        $reviewEmployees = $roster->assignments->filter(fn (RosterAssignment $assignment): bool => $assignment->employee?->removed_at !== null)
            ->map(fn (RosterAssignment $assignment): array => [
                'id' => (int) $assignment->employee->id,
                'name' => (string) $assignment->employee->user->name,
                'professional_role' => ['id' => (int) $assignment->employee->professionalRole->id, 'code' => $assignment->employee->professionalRole->code, 'name' => $assignment->employee->professionalRole->name],
            ])->unique('id')->values()->all();

        return [
            'month' => $month,
            'status' => $roster->status,
            'stale' => $roster->is_stale,
            'generation_result_cleared' => (bool) $roster->generation_result_cleared,
            'version' => (int) $roster->version,
            'classified_absences' => $this->classifiedAbsencesForMonth($month),
            'assignments' => $roster->assignments->sortBy('place_key')->map(fn (RosterAssignment $assignment): array => [
                'assignment_id' => (int) $assignment->id,
                'monthly_roster_id' => (int) $assignment->monthly_roster_id,
                'roster_version' => (int) $assignment->roster->version,
                'occurrence_id' => (int) $assignment->shift_occurrence_id,
                'place_id' => $assignment->place_key,
                'employee_id' => $assignment->employee_id === null ? null : (int) $assignment->employee_id,
                'effective_employee_id' => $classifiedByAssignment->get($assignment->id)?->effective_employee_id === null ? ($assignment->employee_id === null ? null : (int) $assignment->employee_id) : (int) $classifiedByAssignment->get($assignment->id)->effective_employee_id,
                'assignment_history_id' => $classifiedByAssignment->get($assignment->id)?->assignment_history_id === null ? null : (int) $classifiedByAssignment->get($assignment->id)->assignment_history_id,
                'classified_absence' => $classifiedByAssignment->has($assignment->id) ? ['id' => (int) $classifiedByAssignment->get($assignment->id)->classified_absence_id, 'day_id' => (int) $classifiedByAssignment->get($assignment->id)->classified_absence_day_id, 'classification' => $classifiedByAssignment->get($assignment->id)->classification, 'absence_version' => (int) $classifiedByAssignment->get($assignment->id)->absence_version, 'day_version' => (int) $classifiedByAssignment->get($assignment->id)->day_version] : null,
                'employee_name' => $assignment->employee?->user?->name,
                'professional_role' => $assignment->employee?->professionalRole?->name,
                'source' => $assignment->source,
                'source_label' => $assignment->source_label,
                'is_overage' => (bool) $assignment->is_overage,
                'requires_review' => $assignment->employee?->removed_at !== null && Carbon::createFromFormat('!Y-m-d H:i:s', $assignment->occurrence->roster_date->toDateString().' '.substr((string) $assignment->occurrence->version->starts_local, 0, 8), 'Europe/Bucharest')->gte($now),
            ])->values()->all(),
            'review_employees' => $reviewEmployees,
            'vacancies' => $vacancies,
            'monthly_scheduled_hours' => (object) $hours,
            'premium_attainment' => (object) $premiumAttainment,
            'vacancies_fingerprint' => $run === null ? null : hash('sha256', json_encode($vacancies, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'warnings_fingerprint' => $this->warningsFingerprint($this->publicationWarnings($findings)),
            'findings' => $findings,
            'provenance' => $provenance,
            'source_provenance' => $roster->source_provenance,
            'context_complete' => $validation->contextComplete,
        ];
    }

    /** @return array<int, array{employee_id: int, name: string, monthly_scheduled_hours: float}> */
    public function replacementCandidates(int $assignmentId): array
    {
        $assignment = RosterAssignment::query()->with('roster')->findOrFail($assignmentId);
        $roster = MonthlyRoster::query()->whereKey($assignment->monthly_roster_id)->firstOrFail();
        abort_unless($roster->status === 'published' && ! $roster->is_stale, 409, 'Graficul s-a schimbat sau nu mai este publicat.');
        $month = $roster->roster_month->format('Y-m');
        $base = $this->snapshotWithAssignments($month, $roster);
        $candidates = [];
        foreach (Employee::query()->whereNull('removed_at')->with('user')->orderBy('id')->get() as $employee) {
            $snapshot = $base;
            $this->setAssignment($snapshot, (string) $assignment->place_key, (int) $employee->id);
            $validation = $this->validator->validate($snapshot);
            if (! $validation->isValid()) {
                continue;
            }
            $candidates[] = [
                'employee_id' => (int) $employee->id,
                'name' => (string) $employee->user->name,
                'monthly_scheduled_hours' => (float) ($validation->monthlyScheduledHours[(int) $employee->id] ?? 0),
            ];
        }

        usort($candidates, fn (array $a, array $b): int => $a['monthly_scheduled_hours'] <=> $b['monthly_scheduled_hours'] ?: $a['employee_id'] <=> $b['employee_id']);

        return $candidates;
    }

    public function replacementCandidateHours(int $assignmentId, int $candidateEmployeeId): ?float
    {
        foreach ($this->replacementCandidates($assignmentId) as $candidate) {
            if ($candidate['employee_id'] === $candidateEmployeeId) {
                return $candidate['monthly_scheduled_hours'];
            }
        }

        return null;
    }

    private function premiumAttainment(array $snapshot, string $month): array
    {
        $counts = [];
        foreach ($snapshot['occurrences'] as $occurrence) {
            if (! str_starts_with($occurrence['roster_date'], $month)) {
                continue;
            }
            foreach ($occurrence['staffing_places'] as $place) {
                $employeeId = $place['assigned_employee_id'] ?? null;
                if ($employeeId === null) {
                    continue;
                }
                $id = (string) $employeeId;
                $period = $occurrence['shift_period'];
                $isTwelveHours = (int) $occurrence['configured_duration_hours'] === 12;
                $counts[$id][$period] = ($counts[$id][$period] ?? 0) + 1;
                if ($isTwelveHours && in_array($period, ['morning', 'night'], true)) {
                    $counts[$id]['afternoon'] = ($counts[$id]['afternoon'] ?? 0) + 0.5;
                }
            }
        }
        $result = [];
        foreach ($snapshot['employees'] as $employee) {
            $id = (string) $employee['employee_id'];
            $leaveDays = count(array_unique(array_map(fn (array $mark): string => $mark['date'], array_filter($employee['planning_marks'], fn (array $mark): bool => str_starts_with($mark['date'], $month) && ($mark['mark'] === 'C' || ($mark['classified_absence'] ?? null) === 'CO')))));
            $target = $leaveDays >= 5 ? 4 : 5;
            $attainment = $counts[$id] ?? [];
            $complete = ($attainment['morning'] ?? 0) >= $target && ($attainment['afternoon'] ?? 0) >= $target && ($attainment['night'] ?? 0) >= $target;
            $result[$id] = ['eligible' => (bool) ($employee['shift_premium_eligible'] ?? false), 'attained' => (bool) ($employee['shift_premium_eligible'] ?? false) && $complete, 'morning' => $attainment['morning'] ?? 0, 'afternoon' => $attainment['afternoon'] ?? 0, 'night' => $attainment['night'] ?? 0, 'target' => $target];
        }

        return $result;
    }

    /** @return array<string, mixed> */
    public function readPublishedForEmployee(string $month, ?int $employeeId): array
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->where('status', 'published')->first();
        if ($roster === null) {
            return ['month' => $month, 'status' => 'unpublished', 'assignments' => [], 'personal_marks' => [], 'classified_absences' => $this->classifiedAbsencesForMonth($month, $employeeId)];
        }

        return [
            'month' => $month,
            'status' => 'published',
            'version' => (int) $roster->version,
            'personal_marks' => $this->publishedPersonalMarks($month, $employeeId),
            'classified_absences' => $this->classifiedAbsencesForMonth($month, $employeeId),
            'assignments' => $roster->assignments()->whereNotNull('employee_id')->with(['employee.user', 'employee.professionalRole'])
                ->orderBy('shift_occurrence_id')->orderBy('place_key')->get()->map(fn (RosterAssignment $assignment): array => [
                    'occurrence_id' => (int) $assignment->shift_occurrence_id,
                    'place_id' => (string) $assignment->place_key,
                    'employee_id' => (int) $assignment->employee_id,
                    'employee_name' => $assignment->employee?->user?->name,
                    'professional_role' => $assignment->employee?->professionalRole?->name,
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function readPublishedForDepartment(string $month): array
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->where('status', 'published')->first();
        if ($roster === null) {
            return ['month' => $month, 'status' => 'unpublished', 'assignments' => [], 'classified_absences' => $this->classifiedAbsencesForMonth($month)];
        }

        return [
            'month' => $month,
            'status' => 'published',
            'version' => (int) $roster->version,
            'classified_absences' => $this->classifiedAbsencesForMonth($month),
            'assignments' => $roster->assignments()->whereNotNull('employee_id')->with(['employee.user', 'employee.professionalRole'])
                ->orderBy('shift_occurrence_id')->orderBy('place_key')->get()->map(fn (RosterAssignment $assignment): array => [
                    'occurrence_id' => (int) $assignment->shift_occurrence_id,
                    'place_id' => (string) $assignment->place_key,
                    'employee_id' => (int) $assignment->employee_id,
                    'employee_name' => $assignment->employee?->user?->name,
                    'professional_role' => $assignment->employee?->professionalRole?->name,
                ])->all(),
        ];
    }

    /** @return array<int, array{date: string, mark: string}> */
    public function publishedPersonalMarks(string $month, ?int $employeeId): array
    {
        if ($employeeId === null || ! MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->where('status', 'published')->exists()) {
            return [];
        }

        return DB::table('roster_inputs')->where('employee_id', $employeeId)
            ->whereBetween('roster_date', [$month.'-01', Carbon::parse($month.'-01')->endOfMonth()->toDateString()])
            ->whereIn('mark', ['C', 'L'])->orderBy('roster_date')
            ->get(['roster_date', 'mark'])->map(fn (object $input): array => [
                'date' => Carbon::parse($input->roster_date)->toDateString(),
                'mark' => (string) $input->mark,
            ])->all();
    }

    /** @return array<string, mixed> */
    public function generate(string $month, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $actor): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status === 'published', 409, 'Un grafic publicat nu poate fi regenerat.');
            $this->lockEmployees();
            $this->normalizeStoredPlaces($month, $roster, $actor);
            $this->reconcileOverages($roster, $actor);
            $this->prepareOveragesForGeneration($roster, $actor);
            $now = Carbon::now('Europe/Bucharest');
            $seedAssignments = $this->allAssignments($roster);
            $preserved = $this->preservedAssignments($roster);
            $boundary = $this->boundaryContext($month);
            $snapshot = $this->snapshots->build($month, $preserved, $boundary, $seedAssignments);
            $result = $this->optimization->optimize($snapshot);
            $freshSnapshot = $this->snapshots->build($month, $preserved, $this->boundaryContext($month), $seedAssignments, false);
            $beforeFingerprint = $this->fingerprint($snapshot);
            $afterFingerprint = $this->fingerprint($freshSnapshot);
            if (! hash_equals($beforeFingerprint, $afterFingerprint) || ! hash_equals($result['solver']['input_fingerprint'], $this->requestFingerprint($freshSnapshot))) {
                abort(409, 'Datele graficului s-au schimbat în timpul generării. Reîncercați.');
            }
            $this->assertOpen($month);

            $runNumber = ((int) $roster->runs()->max('run_number')) + 1;
            $solver = $result['solver'];
            $vacancies = array_map(fn (array $finding): array => [
                'place_id' => (string) $finding['place_id'],
                'finding_code' => $finding['finding_code'],
                'explanation' => $finding['explanation'],
            ], $solver['unfilled_places']);
            $findings = $this->serializeFindings($result['validation']);
            $findings['audit_events'] = $roster->findings['audit_events'] ?? [];
            $run = RosterGenerationRun::query()->create([
                'monthly_roster_id' => $roster->id,
                'run_number' => $runNumber,
                'input_fingerprint' => $solver['input_fingerprint'],
                'solver_identity' => $solver['solver_identity'],
                'solver_status' => $solver['status'],
                'optimality_proven' => $solver['optimality_proven'],
                'context_complete' => $solver['context_complete'],
                'elapsed_ms' => $solver['elapsed_ms'],
                'vacancies' => $vacancies,
                'findings' => $findings,
                'provenance' => [
                    'run_number' => $runNumber,
                    'created_at' => now()->toIso8601String(),
                    'created_by_user_id' => (int) $actor->id,
                    'input_fingerprint' => $solver['input_fingerprint'],
                    'solver_identity' => $solver['solver_identity'],
                    'solver_status' => $solver['status'],
                    'optimality_proven' => $solver['optimality_proven'],
                    'objective_values' => $solver['objective_values'] ?? [],
                    'elapsed_ms' => $solver['elapsed_ms'],
                ],
            ]);
            $this->persistAssignments($roster, $result['snapshot'], $actor);
            $roster->fill(['status' => 'draft', 'is_stale' => false, 'generation_result_cleared' => false, 'input_fingerprint' => $solver['input_fingerprint'], 'vacancies' => $vacancies, 'findings' => $findings, 'version' => $roster->version + 1])->save();

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function correct(string $month, string $placeId, ?int $employeeId, User $actor, bool $confirmAvailability = false): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $placeId, $employeeId, $actor, $confirmAvailability): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status === 'published', 409, 'Deschideți o revizie a graficului publicat înainte de corectare.');
            abort_if($roster->status !== 'draft' || $roster->is_stale, 409, 'Generați din nou graficul înainte de corectare.');
            $beforeState = $this->manualState($roster, $month);
            $nextMonth = Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');
            abort_if(MonthlyRoster::query()->whereDate('roster_month', $nextMonth.'-01')->where('status', 'published')->exists(), 409, 'Următoarea lună publicată necesită previzualizarea și rezolvarea comună a conflictului.');
            $existing = $roster->assignments()->with('occurrence.version')->where('place_key', $placeId)->firstOrFail();
            abort_if($this->hasStarted($existing, Carbon::now('Europe/Bucharest')), 409, 'Tura a început și nu mai poate fi modificată.');
            $previousEmployeeId = $existing->employee_id;
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            $replacedMark = null;
            if ($employeeId !== null) {
                $occurrenceDate = $existing->occurrence->roster_date->toDateString();
                $this->assertNoClassifiedAbsence($employeeId, $occurrenceDate);
                $input = DB::table('roster_inputs')->where('employee_id', $employeeId)->whereDate('roster_date', $occurrenceDate)->first();
                if ($input !== null && in_array($input->mark, ['C', 'L', 'E'], true)) {
                    abort_unless($confirmAvailability, 422, 'Confirmați că angajatul este disponibil pentru a înlocui marcajul de planificare.');
                    $replacedMark = $input->mark;
                    foreach ($snapshot['employees'] as &$employee) {
                        if ((int) $employee['employee_id'] === $employeeId) {
                            $employee['planning_marks'] = array_values(array_filter($employee['planning_marks'], fn (array $mark): bool => $mark['date'] !== $occurrenceDate));
                        }
                    }
                    unset($employee);
                }
            }
            $found = false;
            foreach ($snapshot['occurrences'] as &$occurrence) {
                foreach ($occurrence['staffing_places'] as &$place) {
                    if ((string) $place['place_id'] === $placeId && empty($place['replaced_by_place_id'])) {
                        $place['assigned_employee_id'] = $employeeId;
                        $found = true;
                    }
                }
                unset($place);
            }
            unset($occurrence);
            abort_unless($found, 422, 'Locul de personal nu aparține graficului selectat.');
            $validation = $this->validator->validate($snapshot);
            abort_unless($validation->isValid(), 422, 'Corectarea încalcă regulile graficului.');

            if ($replacedMark !== null) {
                DB::table('roster_inputs')->where('employee_id', $employeeId)->whereDate('roster_date', $occurrenceDate)->delete();
            }
            $existing->fill(['employee_id' => $employeeId, 'source' => 'manual'])->save();
            if ($employeeId === null) {
                $this->reconcileOverages($roster, $actor);
                $snapshot = $this->snapshotWithAssignments($month, $roster);
                $validation = $this->validator->validate($snapshot);
                abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
            }
            DB::table('roster_assignment_history')->insert([
                'monthly_roster_id' => $roster->id,
                'shift_occurrence_id' => $existing->shift_occurrence_id,
                'place_key' => $placeId,
                'previous_employee_id' => $previousEmployeeId,
                'current_employee_id' => $employeeId,
                'changed_by_user_id' => $actor->id,
                'source' => 'manual',
                'reason' => null,
                'created_at' => now(),
            ]);
            $run = $roster->runs()->orderByDesc('run_number')->first();
            if ($run !== null) {
                $oldVacancies = collect($run->vacancies)->keyBy('place_id');
                $vacancies = array_map(fn (RosterFinding $finding): array => [
                    'place_id' => $finding->placeId,
                    'finding_code' => $finding->code,
                    'explanation' => $oldVacancies->get($finding->placeId)['explanation'] ?? 'Locul de personal nu este acoperit.',
                ], $validation->shortages);
                $run->vacancies = $vacancies;
                $roster->vacancies = $vacancies;
                $run->findings = $this->serializeFindings($validation);
                $run->save();
            }
            $auditEvents = $roster->findings['audit_events'] ?? [];
            $currentFindings = $this->serializeFindings($validation);
            $currentFindings['audit_events'] = $auditEvents;
            $roster->findings = $currentFindings;
            $roster->save();
            if ($replacedMark !== null) {
                $this->appendAuditEvent($roster, ['type' => 'planning_mark_replaced', 'employee_id' => $employeeId, 'date' => $occurrenceDate, 'mark' => $replacedMark, 'place_id' => $placeId, 'actor_id' => (int) $actor->id, 'created_at' => now()->toIso8601String()]);
            }
            $roster->increment('version');
            $this->recordManualAction($roster, null, $actor, $beforeState, $this->manualState($roster, $month));

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function undo(string $month, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $actor): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status === 'published' || $roster->is_stale, 409, 'Graficul nu permite anularea modificărilor.');
            $action = DB::table('roster_manual_actions')->where('monthly_roster_id', $roster->id)->whereNull('revision_id')->whereNull('undone_at')->orderByDesc('id')->lockForUpdate()->first();
            abort_if($action === null, 409, 'Nu există modificări care pot fi anulate.');
            $before = json_decode($action->before_state, true, flags: JSON_THROW_ON_ERROR);
            $this->restoreManualState($roster, $month, $before, $actor);
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            $validation = $this->validator->validate($snapshot);
            abort_unless($validation->isValid(), 422, 'Anularea ar încălca regulile de planificare.');
            DB::table('roster_manual_actions')->where('id', $action->id)->update(['undone_at' => now(), 'updated_at' => now()]);
            $this->refreshRunFindings($roster, $validation);
            $roster->increment('version');

            return $this->read($month);
        }, 3);
    }

    public function openRevision(string $month, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month): array {
            $roster = $this->lockRoster($month);
            abort_unless($roster->status === 'published', 409, 'Graficul publicat nu este eligibil pentru revizie.');
            $upcoming = ShiftOccurrence::query()->with('version')->whereBetween('roster_date', [$month.'-01', Carbon::parse($month.'-01')->endOfMonth()->toDateString()])->get()->contains(fn (ShiftOccurrence $occurrence): bool => Carbon::createFromFormat('!Y-m-d H:i:s', $occurrence->roster_date->toDateString().' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest')->gt(Carbon::now('Europe/Bucharest')));
            abort_unless($upcoming, 409, 'Graficul nu mai conține ture care pot fi modificate.');
            $revision = DB::table('roster_revisions')->where('monthly_roster_id', $roster->id)->lockForUpdate()->first();
            if ($revision === null) {
                $assignments = $roster->assignments()->get()->map(fn (RosterAssignment $row): array => [
                    'occurrence_id' => (int) $row->shift_occurrence_id, 'place_key' => $row->place_key,
                    'employee_id' => $row->employee_id === null ? null : (int) $row->employee_id,
                    'source' => $row->source, 'source_label' => $row->source_label, 'is_overage' => (bool) $row->is_overage,
                    'overage_requirement_id' => $row->overage_requirement_id === null ? null : (int) $row->overage_requirement_id,
                ])->all();
                $inputs = $this->manualState($roster, $month)['inputs'];
                $id = DB::table('roster_revisions')->insertGetId([
                    'monthly_roster_id' => $roster->id, 'base_version' => (int) $roster->version,
                    'assignments' => json_encode($assignments, JSON_THROW_ON_ERROR), 'inputs' => json_encode($inputs, JSON_THROW_ON_ERROR),
                    'findings' => json_encode($roster->findings ?? [], JSON_THROW_ON_ERROR), 'actions' => json_encode([], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $revision = DB::table('roster_revisions')->where('id', $id)->first();
            }
            abort_unless((int) $revision->base_version === (int) $roster->version, 409, 'Graficul publicat s-a modificat. Reîncărcați luna înainte de a continua.');

            return $this->revisionResponse($month, $roster, $revision, ['assignments' => json_decode($revision->assignments, true, flags: JSON_THROW_ON_ERROR), 'inputs' => json_decode($revision->inputs, true, flags: JSON_THROW_ON_ERROR)]);
        }, 3);
    }

    public function readRevision(string $month, int $revisionId): array
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->firstOrFail();
        $revision = DB::table('roster_revisions')->where('id', $revisionId)->where('monthly_roster_id', $roster->id)->firstOrFail();
        abort_unless((int) $revision->base_version === (int) $roster->version, 409, 'Graficul publicat s-a modificat. Reîncărcați revizia.');

        return $this->revisionResponse($month, $roster, $revision, ['assignments' => json_decode($revision->assignments, true, flags: JSON_THROW_ON_ERROR), 'inputs' => json_decode($revision->inputs, true, flags: JSON_THROW_ON_ERROR)]);
    }

    public function discardRevision(string $month, int $revisionId): void
    {
        $this->assertOpen($month);
        $roster = $this->lockRoster($month);
        abort_unless($roster->status === 'published', 409);
        DB::table('roster_revisions')->where('id', $revisionId)->where('monthly_roster_id', $roster->id)->delete();
    }

    public function assignRevision(string $month, int $revisionId, int $occurrenceId, ?int $employeeId, bool $confirmAvailability = false, ?int $removeEmployeeId = null): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $revisionId, $occurrenceId, $employeeId, $confirmAvailability, $removeEmployeeId): array {
            $roster = $this->lockRoster($month);
            abort_unless($roster->status === 'published', 409, 'Revizia nu mai poate fi modificată.');
            $revision = DB::table('roster_revisions')->where('id', $revisionId)->where('monthly_roster_id', $roster->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $revision->base_version === (int) $roster->version, 409, 'Graficul publicat s-a modificat. Reîncărcați revizia.');
            $state = ['assignments' => json_decode($revision->assignments, true, flags: JSON_THROW_ON_ERROR), 'inputs' => json_decode($revision->inputs, true, flags: JSON_THROW_ON_ERROR)];
            $before = $state;
            $occurrence = ShiftOccurrence::query()->with('version')->whereKey($occurrenceId)->whereBetween('roster_date', [$month.'-01', Carbon::parse($month.'-01')->endOfMonth()->toDateString()])->firstOrFail();
            $startsAt = Carbon::createFromFormat('!Y-m-d H:i:s', $occurrence->roster_date->toDateString().' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
            abort_if($startsAt->lte(Carbon::now('Europe/Bucharest')), 409, 'Tura a început și nu mai poate fi modificată.');
            if ($employeeId === null) {
                abort_if($removeEmployeeId === null, 422, 'Selectați atribuirea care trebuie eliminată.');
                foreach ($state['assignments'] as $index => $row) {
                    if ((int) $row['occurrence_id'] !== $occurrenceId || (int) ($row['employee_id'] ?? 0) !== $removeEmployeeId) {
                        continue;
                    }
                    if (! empty($row['is_overage'])) {
                        unset($state['assignments'][$index]);
                    } else {
                        $state['assignments'][$index]['employee_id'] = null;
                        $state['assignments'][$index]['source'] = 'generated';
                    }
                }
                $state['assignments'] = array_values($state['assignments']);
                $state = $this->reconcileRevisionOverages($month, $state);
                $validation = $this->validator->validate($this->snapshotForState($month, $state));
                abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
                $actions = json_decode($revision->actions, true, flags: JSON_THROW_ON_ERROR);
                $actions[] = ['before' => $before, 'after' => $state, 'actor_id' => (int) auth()->id(), 'created_at' => now()->toIso8601String()];
                DB::table('roster_revisions')->where('id', $revisionId)->update(['assignments' => json_encode($state['assignments'], JSON_THROW_ON_ERROR), 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'updated_at' => now()]);

                return $this->revisionResponse($month, $roster, $revision, $state);
            }
            if (collect($state['assignments'])->contains(fn (array $row): bool => (int) $row['occurrence_id'] === $occurrenceId && (int) ($row['employee_id'] ?? 0) === $employeeId)) {
                return $this->revisionResponse($month, $roster, $revision, $state);
            }
            $snapshot = $this->snapshotForState($month, $state);
            $target = collect($snapshot['occurrences'])->firstWhere('occurrence_id', $occurrenceId);
            abort_if($target === null, 422, 'Tura selectată nu aparține graficului.');
            // Legacy imported substitutes can occupy a regular place in storage.
            // Move the existing row within this editable shift before choosing a vacancy.
            foreach ($target['staffing_places'] as $place) {
                if (($place['assigned_employee_id'] ?? null) === null || ! empty($place['manual_overage'])) {
                    continue;
                }
                $originalIndex = collect($state['assignments'])->search(fn (array $row): bool => (int) $row['occurrence_id'] === $occurrenceId && (int) ($row['employee_id'] ?? 0) === (int) $place['assigned_employee_id']);
                if ($originalIndex === false || $state['assignments'][$originalIndex]['place_key'] === (string) $place['place_id']) {
                    continue;
                }
                $targetIndex = collect($state['assignments'])->search(fn (array $row): bool => $row['place_key'] === (string) $place['place_id']);
                if ($targetIndex !== false) {
                    abort_if($state['assignments'][$targetIndex]['employee_id'] !== null, 409, 'Locul de personal este deja ocupat.');
                    unset($state['assignments'][$targetIndex]);
                }
                $state['assignments'][$originalIndex]['place_key'] = (string) $place['place_id'];
            }
            $state['assignments'] = array_values($state['assignments']);
            $candidates = $this->manualCandidatePlaces($snapshot, $target, $employeeId);
            abort_if($candidates->isEmpty(), 422, 'Angajatul nu este eligibil pentru această tură.');
            $date = $occurrence->roster_date->toDateString();
            $this->assertNoClassifiedAbsence($employeeId, $date);
            $mark = collect($state['inputs'])->first(fn (array $input): bool => (int) $input['employee_id'] === $employeeId && $input['date'] === $date && in_array($input['mark'], ['C', 'L', 'E'], true));
            if ($mark !== null) {
                abort_unless($confirmAvailability, 422, 'Confirmați că angajatul este disponibil pentru a înlocui marcajul de planificare.');
                $state['inputs'] = array_values(array_filter($state['inputs'], fn (array $input): bool => ! ((int) $input['employee_id'] === $employeeId && $input['date'] === $date)));
            }
            $state['assignments'] = array_values(array_filter($state['assignments'], function (array $row) use ($employeeId, $date): bool {
                if ((int) ($row['employee_id'] ?? 0) !== $employeeId) {
                    return true;
                }
                $rowOccurrence = ShiftOccurrence::query()->with('version')->find($row['occurrence_id']);
                if ($rowOccurrence?->roster_date->toDateString() !== $date) {
                    return true;
                }
                $start = Carbon::createFromFormat('!Y-m-d H:i:s', $date.' '.substr((string) $rowOccurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
                abort_if($start->lte(Carbon::now('Europe/Bucharest')), 409, 'Tura a început și nu mai poate fi modificată.');

                return false;
            }));
            $candidate = $candidates->first(fn (array $place): bool => ! collect($state['assignments'])->contains(fn (array $row): bool => $row['place_key'] === (string) $place['place_id'] && ($row['employee_id'] ?? null) !== null));
            $isOverage = $candidate === null;
            $candidate ??= $candidates->first(fn (array $place): bool => ($place['role_code'] ?? null) === $this->employeeRoleCode($employeeId)) ?? $candidates->first();
            $placeKey = $isOverage ? 'overage:'.Str::uuid() : (string) $candidate['place_id'];
            $state['assignments'] = array_values(array_filter($state['assignments'], fn (array $row): bool => $row['place_key'] !== $placeKey));
            $state['assignments'][] = [
                'occurrence_id' => $occurrenceId, 'place_key' => $placeKey, 'employee_id' => $employeeId,
                'source' => 'manual', 'source_label' => null, 'is_overage' => $isOverage,
                'overage_requirement_id' => $isOverage ? (int) $candidate['requirement_id'] : null,
            ];
            $state = $this->reconcileRevisionOverages($month, $state);
            $validation = $this->validator->validate($this->snapshotForState($month, $state));
            abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
            $actions = json_decode($revision->actions, true, flags: JSON_THROW_ON_ERROR);
            $actions[] = ['before' => $before, 'after' => $state, 'actor_id' => (int) auth()->id(), 'created_at' => now()->toIso8601String()];
            $findings = $this->serializeFindings($validation);
            DB::table('roster_revisions')->where('id', $revisionId)->update(['assignments' => json_encode($state['assignments'], JSON_THROW_ON_ERROR), 'inputs' => json_encode($state['inputs'], JSON_THROW_ON_ERROR), 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'findings' => json_encode($findings, JSON_THROW_ON_ERROR), 'updated_at' => now()]);

            return $this->revisionResponse($month, $roster, $revision, $state);
        }, 3);
    }

    public function undoRevision(string $month, int $revisionId): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $revisionId): array {
            $roster = $this->lockRoster($month);
            abort_unless($roster->status === 'published', 409, 'Revizia nu mai poate fi modificată.');
            $revision = DB::table('roster_revisions')->where('id', $revisionId)->where('monthly_roster_id', $roster->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $revision->base_version === (int) $roster->version, 409, 'Graficul publicat s-a modificat. Reîncărcați revizia.');
            $actions = json_decode($revision->actions, true, flags: JSON_THROW_ON_ERROR);
            abort_if($actions === [], 409, 'Nu există modificări care pot fi anulate.');
            $action = array_pop($actions);
            $state = $action['before'];
            $state = $this->reconcileRevisionOverages($month, $state);
            $current = collect(json_decode($revision->assignments, true, flags: JSON_THROW_ON_ERROR))->keyBy('place_key');
            $restored = collect($state['assignments'])->keyBy('place_key');
            foreach ($current->keys()->merge($restored->keys())->unique() as $key) {
                $old = $current->get($key);
                $new = $restored->get($key);
                if (($old['employee_id'] ?? null) === ($new['employee_id'] ?? null)) {
                    continue;
                }
                $occurrence = ShiftOccurrence::query()->with('version')->findOrFail(($old ?? $new)['occurrence_id']);
                $startsAt = Carbon::createFromFormat('!Y-m-d H:i:s', $occurrence->roster_date->toDateString().' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
                abort_if($startsAt->lte(Carbon::now('Europe/Bucharest')), 409, 'Tura a început și nu mai poate fi modificată.');
            }
            $validation = $this->validator->validate($this->snapshotForState($month, $state));
            abort_unless($validation->isValid(), 422, 'Anularea ar încălca regulile de planificare.');
            $findings = $this->serializeFindings($validation);
            DB::table('roster_revisions')->where('id', $revisionId)->update(['assignments' => json_encode($state['assignments'], JSON_THROW_ON_ERROR), 'inputs' => json_encode($state['inputs'], JSON_THROW_ON_ERROR), 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'findings' => json_encode($findings, JSON_THROW_ON_ERROR), 'updated_at' => now()]);

            return $this->revisionResponse($month, $roster, $revision, $state);
        }, 3);
    }

    public function saveRevisionInputs(string $month, int $revisionId, array $entries, User $actor): array
    {
        $this->assertOpen($month);
        $this->assertPlanningMarkEntriesCompatible($entries);

        return DB::transaction(function () use ($month, $revisionId, $entries, $actor): array {
            $roster = $this->lockRoster($month);
            abort_unless($roster->status === 'published', 409, 'Revizia nu mai poate fi modificată.');
            $revision = DB::table('roster_revisions')->where('id', $revisionId)->where('monthly_roster_id', $roster->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $revision->base_version === (int) $roster->version, 409, 'Graficul publicat s-a modificat. Reîncărcați revizia.');
            $state = ['assignments' => json_decode($revision->assignments, true, flags: JSON_THROW_ON_ERROR), 'inputs' => json_decode($revision->inputs, true, flags: JSON_THROW_ON_ERROR)];
            $before = $state;
            $state['inputs'] = $entries;
            $marksByEmployeeDate = collect($entries)->filter(fn (array $input): bool => in_array($input['mark'], ['C', 'L', 'E'], true))->keyBy(fn (array $input): string => $input['employee_id'].':'.$input['date']);
            foreach ($state['assignments'] as $index => $assignment) {
                if (($assignment['employee_id'] ?? null) === null) {
                    continue;
                }
                $occurrence = ShiftOccurrence::query()->with('version')->find($assignment['occurrence_id']);
                $date = $occurrence?->roster_date->toDateString();
                $mark = $marksByEmployeeDate->get($assignment['employee_id'].':'.$date);
                if ($mark === null) {
                    continue;
                }
                $startsAt = Carbon::createFromFormat('!Y-m-d H:i:s', $date.' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
                abort_if($startsAt->lte(Carbon::now('Europe/Bucharest')), 409, 'Tura a început și marcajul nu poate elimina atribuirea.');
                if (! empty($assignment['is_overage'])) {
                    unset($state['assignments'][$index]);
                } else {
                    $state['assignments'][$index]['employee_id'] = null;
                    $state['assignments'][$index]['source'] = 'generated';
                }
            }
            $state['assignments'] = array_values($state['assignments']);
            $state = $this->reconcileRevisionOverages($month, $state);
            $validation = $this->validator->validate($this->snapshotForState($month, $state));
            abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
            $actions = json_decode($revision->actions, true, flags: JSON_THROW_ON_ERROR);
            $actions[] = ['before' => $before, 'after' => $state, 'actor_id' => (int) $actor->id, 'created_at' => now()->toIso8601String()];
            $findings = $this->serializeFindings($validation);
            DB::table('roster_revisions')->where('id', $revisionId)->update(['assignments' => json_encode($state['assignments'], JSON_THROW_ON_ERROR), 'inputs' => json_encode($entries, JSON_THROW_ON_ERROR), 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'findings' => json_encode($findings, JSON_THROW_ON_ERROR), 'updated_at' => now()]);

            return $this->revisionResponse($month, $roster, $revision, $state);
        }, 3);
    }

    public function republishRevision(string $month, int $revisionId, string $vacanciesFingerprint, string $warningsFingerprint, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $revisionId, $vacanciesFingerprint, $warningsFingerprint, $actor): array {
            $roster = $this->lockRoster($month);
            abort_unless($roster->status === 'published', 409, 'Graficul nu mai poate fi republicat.');
            $revision = DB::table('roster_revisions')->where('id', $revisionId)->where('monthly_roster_id', $roster->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $revision->base_version === (int) $roster->version, 409, 'Graficul publicat s-a modificat. Revizia trebuie reîncărcată.');
            $state = ['assignments' => json_decode($revision->assignments, true, flags: JSON_THROW_ON_ERROR), 'inputs' => json_decode($revision->inputs, true, flags: JSON_THROW_ON_ERROR)];
            $currentAssignments = $roster->assignments()->with('occurrence.version')->get()->keyBy('place_key');
            $revisionAssignments = collect($state['assignments'])->keyBy('place_key');
            foreach ($currentAssignments as $key => $currentAssignment) {
                $next = $revisionAssignments->get($key);
                $changed = $next === null || (int) ($next['employee_id'] ?? 0) !== (int) ($currentAssignment->employee_id ?? 0);
                if ($changed) {
                    abort_unless(! $this->hasStarted($currentAssignment, Carbon::now('Europe/Bucharest')), 409, 'Revizia modifică o tură care a început.');
                }
            }
            foreach ($revisionAssignments as $key => $next) {
                if ($currentAssignments->has($key) || ($next['employee_id'] ?? null) === null) {
                    continue;
                }
                $occurrence = ShiftOccurrence::query()->with('version')->findOrFail($next['occurrence_id']);
                $startsAt = Carbon::createFromFormat('!Y-m-d H:i:s', $occurrence->roster_date->toDateString().' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
                abort_if($startsAt->lte(Carbon::now('Europe/Bucharest')), 409, 'Revizia adaugă o tură care a început.');
            }
            $snapshot = $this->snapshotForState($month, $state);
            $validation = $this->validator->validate($snapshot);
            abort_unless($this->publicationIsValid($validation), 409, 'Revizia conține atribuiri sau date invalide.');
            $vacancies = $this->decorateVacancies($roster, $validation->shortages);
            $actualVacancies = hash('sha256', json_encode($vacancies, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $warnings = $this->publicationWarnings($this->serializeFindings($validation));
            abort_unless(hash_equals($actualVacancies, $vacanciesFingerprint), 409, 'Lista locurilor neacoperite s-a modificat. Confirmați lista actuală.');
            abort_unless(hash_equals($this->warningsFingerprint($warnings), $warningsFingerprint), 409, 'Avertismentele graficului s-au modificat. Confirmați lista actuală.');
            $this->restoreManualState($roster, $month, $state, $actor);
            $this->refreshRunFindings($roster, $validation);
            if ($warnings !== []) {
                $this->appendAuditEvent($roster, ['type' => 'scheduling_warnings_acknowledged', 'warnings' => $warnings, 'actor_id' => (int) $actor->id, 'created_at' => now()->toIso8601String()]);
            }
            $roster->fill(['status' => 'published', 'version' => $roster->version + 1, 'published_at' => now()])->save();
            DB::table('roster_revisions')->where('id', $revisionId)->delete();

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function assignDirect(string $month, int $occurrenceId, ?int $employeeId, User $actor, bool $confirmAvailability = false, ?int $removeEmployeeId = null): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $occurrenceId, $employeeId, $actor, $confirmAvailability, $removeEmployeeId): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status === 'published' || $roster->is_stale, 409, 'Graficul nu este disponibil pentru editare.');
            $this->lockEmployees();
            $occurrence = ShiftOccurrence::query()->with('version')->whereKey($occurrenceId)->whereBetween('roster_date', [$month.'-01', Carbon::parse($month.'-01')->endOfMonth()->toDateString()])->firstOrFail();
            $now = Carbon::now('Europe/Bucharest');
            $startsAt = Carbon::createFromFormat('!Y-m-d H:i:s', $occurrence->roster_date->toDateString().' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
            abort_if($startsAt->lte($now), 409, 'Tura a început și nu mai poate fi modificată.');

            if ($employeeId !== null && $roster->assignments()->where('shift_occurrence_id', $occurrenceId)->where('employee_id', $employeeId)->exists()) {
                return $this->read($month);
            }
            $this->normalizeStoredPlaces($month, $roster, $actor, $occurrenceId);
            $before = $this->manualState($roster, $month);
            if ($employeeId === null) {
                abort_if($removeEmployeeId === null, 422, 'Selectați atribuirea care trebuie eliminată.');
                $rows = $roster->assignments()->where('shift_occurrence_id', $occurrenceId)->where('employee_id', $removeEmployeeId)->with('occurrence.version')->get();
                foreach ($rows as $row) {
                    if ($this->hasStarted($row, $now)) {
                        abort(409, 'Tura a început și nu mai poate fi modificată.');
                    }
                    $this->recordHistory($roster, $row, null, $actor, 'Eliminare manuală');
                    if ($row->is_overage) {
                        $row->delete();
                    } else {
                        $row->fill(['employee_id' => null, 'source' => 'generated'])->save();
                    }
                }
                $this->reconcileOverages($roster, $actor);
                $validation = $this->validator->validate($this->snapshotWithAssignments($month, $roster));
                abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
                $this->refreshRunFindings($roster, $validation);
                $roster->increment('version');
                $this->recordManualAction($roster, null, $actor, $before, $this->manualState($roster, $month));

                return $this->read($month);
            }
            $employee = DB::table('employees')->where('id', $employeeId)->first();
            abort_unless($employee !== null, 422, 'Angajatul selectat nu există.');
            $this->assertNoClassifiedAbsence($employeeId, $occurrence->roster_date->toDateString());
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            $target = collect($snapshot['occurrences'])->firstWhere('occurrence_id', $occurrenceId);
            abort_if($target === null, 422, 'Tura selectată nu aparține graficului.');
            $candidatePlaces = $this->manualCandidatePlaces($snapshot, $target, $employeeId);
            $place = $candidatePlaces->first(fn (array $candidate): bool => ($candidate['assigned_employee_id'] ?? null) === null);
            $overage = false;
            if ($place === null) {
                $place = $candidatePlaces->first(fn (array $candidate): bool => ($candidate['role_code'] ?? null) === $this->employeeRoleCode($employeeId)) ?? $candidatePlaces->first();
                abort_if($place === null, 422, 'Angajatul nu este eligibil pentru această tură.');
                $overage = true;
            }
            $mark = DB::table('roster_inputs')->where('employee_id', $employeeId)->whereDate('roster_date', $occurrence->roster_date)->first();
            if ($mark !== null && in_array($mark->mark, ['C', 'L', 'E'], true)) {
                abort_unless($confirmAvailability, 422, 'Confirmați că angajatul este disponibil pentru a înlocui marcajul de planificare.');
                foreach ($snapshot['employees'] as &$employeeRow) {
                    if ((int) $employeeRow['employee_id'] === $employeeId) {
                        $employeeRow['planning_marks'] = array_values(array_filter($employeeRow['planning_marks'], fn (array $item): bool => $item['date'] !== $occurrence->roster_date->toDateString()));
                    }
                }
                unset($employeeRow);
            }
            $prior = $roster->assignments()->where('employee_id', $employeeId)->with('occurrence')->get()
                ->first(fn (RosterAssignment $row): bool => $row->occurrence->roster_date->toDateString() === $occurrence->roster_date->toDateString());
            if ($prior !== null && $prior->shift_occurrence_id !== $occurrenceId) {
                abort_if($this->hasStarted($prior->loadMissing('occurrence.version'), $now), 409, 'Tura a început și nu mai poate fi modificată.');
                $this->recordHistory($roster, $prior, null, $actor, 'Înlocuire directă a turei');
                $prior->delete();
                $priorPlace = collect($snapshot['occurrences'])->firstWhere('occurrence_id', (int) $prior->shift_occurrence_id);
                if ($priorPlace !== null) {
                    foreach ($snapshot['occurrences'] as &$row) {
                        if ((int) $row['occurrence_id'] === (int) $prior->shift_occurrence_id) {
                            foreach ($row['staffing_places'] as &$slot) {
                                if ((string) $slot['place_id'] === $prior->place_key) {
                                    $slot['assigned_employee_id'] = null;
                                }
                            }
                            unset($slot);
                        }
                    }
                    unset($row);
                }
            }

            if ($overage) {
                $placeKey = 'overage:'.Str::uuid();
                $extra = $place;
                $extra['place_id'] = $placeKey;
                $extra['assigned_employee_id'] = $employeeId;
                $extra['manual_overage'] = true;
                foreach ($snapshot['occurrences'] as &$row) {
                    if ((int) $row['occurrence_id'] === $occurrenceId) {
                        $row['staffing_places'][] = $extra;
                    }
                }
                unset($row);
                $roster->assignments()->create(['shift_occurrence_id' => $occurrenceId, 'place_key' => $placeKey, 'employee_id' => $employeeId, 'source' => 'manual', 'is_overage' => true, 'overage_requirement_id' => $place['requirement_id']]);
            } else {
                $placeKey = (string) $place['place_id'];
                $this->setAssignment($snapshot, $placeKey, $employeeId);
                $assignment = $roster->assignments()->where('place_key', $placeKey)->first();
                if ($assignment === null) {
                    $assignment = $roster->assignments()->create(['shift_occurrence_id' => $occurrenceId, 'place_key' => $placeKey, 'employee_id' => null, 'source' => 'generated']);
                }
                $this->recordHistory($roster, $assignment, $employeeId, $actor, 'Atribuire manuală');
                $assignment->fill(['employee_id' => $employeeId, 'source' => 'manual', 'is_overage' => false])->save();
            }
            $validation = $this->validator->validate($snapshot);
            abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
            if ($mark !== null && in_array($mark->mark, ['C', 'L', 'E'], true)) {
                DB::table('roster_inputs')->where('employee_id', $employeeId)->whereDate('roster_date', $occurrence->roster_date)->delete();
                $this->appendAuditEvent($roster, ['type' => 'planning_mark_replaced', 'employee_id' => $employeeId, 'date' => $occurrence->roster_date->toDateString(), 'mark' => $mark->mark, 'place_id' => $placeKey, 'actor_id' => (int) $actor->id, 'created_at' => now()->toIso8601String()]);
            }
            $this->reconcileOverages($roster, $actor);
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            if ($mark !== null && in_array($mark->mark, ['C', 'L', 'E'], true)) {
                foreach ($snapshot['employees'] as &$employeeRow) {
                    if ((int) $employeeRow['employee_id'] === $employeeId) {
                        $employeeRow['planning_marks'] = array_values(array_filter($employeeRow['planning_marks'], fn (array $item): bool => $item['date'] !== $occurrence->roster_date->toDateString()));
                    }
                }
                unset($employeeRow);
            }
            $validation = $this->validator->validate($snapshot);
            abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
            $this->refreshRunFindings($roster, $validation);
            $roster->increment('version');
            $this->recordManualAction($roster, null, $actor, $before, $this->manualState($roster, $month));

            return $this->read($month);
        }, 3);
    }

    public function savePreparation(string $month, array $entries, array $manualAssignments, User $actor): array
    {
        $this->assertOpen($month);
        $this->assertPlanningMarkEntriesCompatible($entries);

        return DB::transaction(function () use ($month, $entries, $manualAssignments, $actor): array {
            $roster = $this->lockRoster($month);
            abort_unless($roster->status === 'empty' || ($roster->status === 'draft' && ($roster->generation_result_cleared || ! $roster->runs()->exists())), 409, 'Pregătirea nu mai este disponibilă după generare.');
            $start = $month.'-01';
            $end = Carbon::parse($start)->endOfMonth()->toDateString();
            DB::table('roster_inputs')->whereBetween('roster_date', [$start, $end])->delete();
            if ($entries !== []) {
                $timestamp = now();
                DB::table('roster_inputs')->insert(array_map(fn (array $entry): array => ['employee_id' => $entry['employee_id'], 'roster_date' => $entry['date'], 'mark' => $entry['mark'], 'created_at' => $timestamp, 'updated_at' => $timestamp], $entries));
            }
            $manualKeys = collect($manualAssignments)->mapWithKeys(fn (array $item): array => [(int) $item['occurrence_id'].':'.(int) $item['employee_id'] => true]);
            $existingManual = $roster->assignments()->where('source', 'manual')->get();
            $preservedManual = $existingManual->filter(fn ($assignment): bool => $manualKeys->has((int) $assignment->shift_occurrence_id.':'.(int) $assignment->employee_id));
            if ($preservedManual->isEmpty()) {
                $roster->assignments()->where('source', 'manual')->delete();
            } else {
                $roster->assignments()->where('source', 'manual')->whereNotIn('id', $preservedManual->pluck('id'))->delete();
            }
            $preservedManualByPair = $preservedManual->keyBy(fn ($assignment): string => (int) $assignment->shift_occurrence_id.':'.(int) $assignment->employee_id);
            $snapshot = $this->snapshots->build($month, [], $this->boundaryContext($month));
            $usedEmployees = [];
            $manualAssignments = collect($manualAssignments)->sortBy(fn (array $item): int => in_array($this->employeeRoleCode((int) $item['employee_id']), ['asistenta-sefa', 'registrator'], true) ? 0 : 1)->all();
            foreach ($manualAssignments as $item) {
                $snapshot = $this->snapshotWithAssignments($month, $roster);
                $occurrenceId = (int) $item['occurrence_id'];
                $employeeId = (int) $item['employee_id'];
                $this->assertNoClassifiedAbsence($employeeId, (string) ShiftOccurrence::query()->whereKey($occurrenceId)->value('roster_date'));
                $occurrenceIndex = null;
                foreach ($snapshot['occurrences'] as $index => $occurrenceRow) {
                    if ((int) $occurrenceRow['occurrence_id'] === $occurrenceId) {
                        $occurrenceIndex = $index;
                    }
                }
                abort_if($occurrenceIndex === null, 422, 'Tura manuală nu aparține lunii selectate.');
                $occurrence = $snapshot['occurrences'][$occurrenceIndex];
                $date = $occurrence['roster_date'];
                $key = $employeeId.':'.$date;
                abort_if(isset($usedEmployees[$key]), 422, 'Angajatul are deja o tură manuală în aceeași zi.');
                $usedEmployees[$key] = true;
                $hardMark = DB::table('roster_inputs')->where('employee_id', $employeeId)->whereDate('roster_date', $date)->whereIn('mark', ['C', 'L', 'E'])->first();
                if ($hardMark !== null) {
                    abort_unless((bool) ($item['confirm_availability'] ?? false), 422, 'Confirmați disponibilitatea angajatului pentru a înlocui marcajul de planificare.');
                    DB::table('roster_inputs')->where('employee_id', $employeeId)->whereDate('roster_date', $date)->delete();
                    foreach ($snapshot['employees'] as &$employeeRow) {
                        if ((int) $employeeRow['employee_id'] === $employeeId) {
                            $employeeRow['planning_marks'] = array_values(array_filter($employeeRow['planning_marks'], fn (array $mark): bool => $mark['date'] !== $date));
                        }
                    }
                    unset($employeeRow);
                    $this->appendAuditEvent($roster, ['type' => 'planning_mark_replaced', 'employee_id' => $employeeId, 'date' => $date, 'mark' => $hardMark->mark, 'actor_id' => (int) $actor->id, 'created_at' => now()->toIso8601String()]);
                }
                $candidate = $this->manualCandidatePlaces($snapshot, $occurrence, $employeeId)
                    ->first(fn (array $place): bool => ! $roster->assignments()->where('place_key', (string) $place['place_id'])->whereNotNull('employee_id')->exists());
                $candidate ??= $this->manualCandidatePlaces($snapshot, $occurrence, $employeeId)->first();
                abort_if($candidate === null, 422, 'Angajatul nu este eligibil pentru tura manuală selectată.');
                if ($preservedManualByPair->has($occurrenceId.':'.$employeeId)) {
                    continue;
                }
                $requirementPlaces = collect($occurrence['staffing_places'])->where('requirement_id', $candidate['requirement_id']);
                $placeKeys = $requirementPlaces->pluck('place_id')->map(fn ($id): string => (string) $id)->all();
                $occupied = $roster->assignments()->where('shift_occurrence_id', $occurrenceId)->whereIn('place_key', $placeKeys)->whereNotNull('employee_id')->count();
                $isOverage = $occupied >= $requirementPlaces->count();
                if ($isOverage) {
                    $roster->assignments()->create(['shift_occurrence_id' => $occurrenceId, 'place_key' => 'overage:'.Str::uuid(), 'employee_id' => $employeeId, 'source' => 'manual', 'is_overage' => true, 'overage_requirement_id' => $candidate['requirement_id']]);
                } else {
                    $place = collect($occurrence['staffing_places'])->first(fn (array $row): bool => (string) $row['requirement_id'] === (string) $candidate['requirement_id'] && ! $roster->assignments()->where('place_key', (string) $row['place_id'])->whereNotNull('employee_id')->exists());
                    if ($place === null) {
                        $place = $candidate;
                    }
                    $placeKey = (string) $place['place_id'];
                    $existing = $roster->assignments()->where('place_key', $placeKey)->first();
                    if ($existing === null) {
                        $roster->assignments()->create(['shift_occurrence_id' => $occurrenceId, 'place_key' => $placeKey, 'employee_id' => $employeeId, 'source' => 'manual']);
                    } else {
                        $existing->fill(['employee_id' => $employeeId, 'source' => 'manual', 'is_overage' => false])->save();
                    }
                }
            }
            $current = $this->snapshotWithAssignments($month, $roster);
            $validation = $this->validator->validate($current);
            abort_unless($validation->isValid(), 422, $this->specificValidationMessage($validation));
            $this->refreshRunFindings($roster, $validation);
            $roster->fill(['is_stale' => false, 'version' => $roster->version + 1])->save();
            $savedInputs = DB::table('roster_inputs')->whereBetween('roster_date', [$start, $end])->orderBy('roster_date')->orderBy('employee_id')->get()->map(fn ($row): array => ['employee_id' => (int) $row->employee_id, 'date' => $row->roster_date, 'mark' => $row->mark])->all();

            return ['roster' => $this->read($month), 'inputs' => $savedInputs];
        }, 3);
    }

    public function revalidateInputs(string $month, User $actor): void
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->first();
        if ($roster === null || $roster->status !== 'draft') {
            return;
        }
        DB::transaction(function () use ($month, $roster, $actor): void {
            $locked = MonthlyRoster::query()->whereKey($roster->id)->lockForUpdate()->firstOrFail();
            $this->reconcileOverages($locked, $actor);
            $validation = $this->validator->validate($this->snapshotWithAssignments($month, $locked));
            $this->refreshRunFindings($locked, $validation);
            $locked->update(['is_stale' => false, 'version' => $locked->version + 1]);
        }, 3);
    }

    public function revalidateExternalChange(string $month): void
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->where('status', 'draft')->first();
        if ($roster === null) {
            return;
        }
        DB::transaction(function () use ($month, $roster): void {
            $locked = MonthlyRoster::query()->whereKey($roster->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                return;
            }
            $snapshot = $this->snapshotWithAssignments($month, $locked);
            $validation = $this->validator->validate($snapshot);
            $knownAssignments = collect($snapshot['occurrences'])->flatMap(fn (array $occurrence): array => array_map(fn (array $place): string => $occurrence['occurrence_id'].':'.$place['assigned_employee_id'], array_filter($occurrence['staffing_places'], fn (array $place): bool => ($place['assigned_employee_id'] ?? null) !== null)))->all();
            $orphanedAssignments = $locked->assignments()->whereNotNull('employee_id')->where('is_overage', false)->get()
                ->contains(fn (RosterAssignment $assignment): bool => ! in_array($assignment->shift_occurrence_id.':'.$assignment->employee_id, $knownAssignments, true));
            $this->refreshRunFindings($locked, $validation);
            $locked->update(['is_stale' => ! $validation->isValid() || $orphanedAssignments, 'version' => $locked->version + 1]);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function clearGenerated(string $month, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $actor): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status !== 'draft' || $roster->is_stale || ! $roster->runs()->exists(), 409, 'Ștergerea este disponibilă doar pentru un grafic generat, editabil și nepublicat.');

            $now = Carbon::now('Europe/Bucharest');
            $cleared = 0;
            $assignments = $roster->assignments()->with('occurrence.version')->whereNotNull('employee_id')->orderBy('id')->get();
            foreach ($assignments as $assignment) {
                if (in_array($assignment->source, ['manual', 'imported'], true) || $this->hasStarted($assignment, $now)) {
                    continue;
                }
                if (! in_array($assignment->source, ['generated', 'preserved'], true)) {
                    continue;
                }

                $this->recordHistory($roster, $assignment, null, $actor, 'Ștergere atribuire generată', 'generated');
                $assignment->fill(['employee_id' => null, 'source' => 'generated'])->save();
                $cleared++;
            }

            $this->assertOpen($month);
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            $this->refreshRunFindings($roster, $this->validator->validate($snapshot));
            $roster->fill(['generation_result_cleared' => true, 'vacancies' => [], 'version' => $roster->version + 1])->save();

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function publish(string $month, string $confirmedVacanciesFingerprint, string $confirmedWarningsFingerprint, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $confirmedVacanciesFingerprint, $confirmedWarningsFingerprint, $actor): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status !== 'draft' || $roster->is_stale, 409, 'Graficul trebuie generat din nou înainte de publicare.');
            $run = $roster->runs()->orderByDesc('run_number')->firstOrFail();
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            $validation = $this->validator->validate($snapshot);
            $vacancies = $this->decorateVacancies($roster, $validation->shortages);
            $vacancyFingerprint = hash('sha256', json_encode($vacancies, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            abort_unless(hash_equals($vacancyFingerprint, $confirmedVacanciesFingerprint), 409, 'Lista locurilor neacoperite s-a modificat. Confirmați lista actuală.');
            abort_unless($this->publicationIsValid($validation), 409, 'Graficul conține atribuiri sau date invalide.');
            $warnings = $this->publicationWarnings($this->serializeFindings($validation));
            $warningsFingerprint = $this->warningsFingerprint($warnings);
            abort_unless(hash_equals($warningsFingerprint, $confirmedWarningsFingerprint), 409, 'Avertismentele graficului s-au modificat. Confirmați lista actuală.');
            $this->refreshRunFindings($roster, $validation);
            if ($warnings !== []) {
                $this->appendAuditEvent($roster, ['type' => 'scheduling_warnings_acknowledged', 'warnings' => $warnings, 'actor_id' => (int) $actor->id, 'created_at' => now()->toIso8601String()]);
            }
            $this->assertOpen($month);
            $roster->fill(['status' => 'published', 'published_at' => now(), 'version' => $roster->version + 1])->save();
            ShiftOccurrence::query()->whereBetween('roster_date', [$month.'-01', Carbon::parse($month.'-01')->endOfMonth()->toDateString()])->update(['status' => 'published']);

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function previewConflict(string $month, string $placeId, ?int $employeeId, User $actor): array
    {
        $this->assertOpen($month);
        $followingMonth = Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');

        return DB::transaction(function () use ($month, $followingMonth, $placeId, $employeeId, $actor): array {
            $current = $this->lockRoster($month);
            $following = $this->lockRoster($followingMonth);
            $this->lockEmployees();
            abort_unless($following->status === 'published', 409, 'Luna următoare nu are un grafic publicat.');
            abort_if($current->status === 'empty' || $current->is_stale, 409, 'Graficul curent trebuie generat înainte de previzualizare.');

            $currentAssignment = $current->assignments()->with('occurrence.version')->where('place_key', $placeId)->firstOrFail();
            abort_if($this->hasStarted($currentAssignment, Carbon::now('Europe/Bucharest')), 409, 'Tura a început și nu mai poate fi modificată.');
            $currentSnapshot = $this->snapshotWithAssignments($month, $current);
            $this->setAssignment($currentSnapshot, $placeId, $employeeId);

            $followingBoundary = $this->boundaryContext($followingMonth);
            $followingBoundary['before'] = ['state' => 'complete', 'assignments' => $this->boundaryAssignments($currentSnapshot)];
            $preserved = $this->preservedAssignments($following);
            $followingSnapshot = $this->snapshots->build($followingMonth, $preserved, $followingBoundary, $this->allAssignments($following), false);
            $result = $this->optimization->optimize($followingSnapshot);
            $currentSnapshot['boundary_context']['after'] = ['state' => 'complete', 'assignments' => $this->boundaryAssignments($result['snapshot'])];
            $currentValidation = $this->validator->validate($currentSnapshot);
            abort_unless($currentValidation->isValid(), 422, 'Corectarea încalcă regulile graficului.');
            $proposal = $this->assignmentRows($result['snapshot']);
            $token = (string) Str::uuid();
            DB::table('roster_conflict_previews')->insert([
                'token' => $token,
                'current_roster_id' => $current->id,
                'following_roster_id' => $following->id,
                'place_key' => $placeId,
                'current_employee_id' => $employeeId,
                'following_assignments' => json_encode($proposal, JSON_THROW_ON_ERROR),
                'current_version' => $current->version,
                'following_version' => $following->version,
                'requested_by_user_id' => $actor->id,
                'expires_at' => now()->addMinutes(15),
                'created_at' => now(),
            ]);

            $previous = $following->assignments()->get()->keyBy('place_key');
            $changes = array_values(array_filter($proposal, fn (array $assignment): bool => $previous->get($assignment['place_id'])?->employee_id !== $assignment['employee_id']));

            return ['preview_token' => $token, 'expires_at' => now()->addMinutes(15)->toIso8601String(), 'current_assignment' => ['place_id' => $placeId, 'employee_id' => $employeeId], 'following_month' => $followingMonth, 'following_assignment_changes' => $changes, 'context_complete' => $result['solver']['context_complete']];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function resolveConflict(string $month, string $token, User $actor): array
    {
        $this->assertOpen($month);
        $followingMonth = Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');

        return DB::transaction(function () use ($month, $followingMonth, $token, $actor): array {
            $preview = DB::table('roster_conflict_previews')->where('token', $token)->lockForUpdate()->first();
            abort_if($preview === null || $preview->resolved_at !== null || $preview->requested_by_user_id !== $actor->id || Carbon::parse($preview->expires_at)->lte(now()), 409, 'Previzualizarea nu mai este valabilă.');
            $current = $this->lockRoster($month);
            $following = $this->lockRoster($followingMonth);
            $this->lockEmployees();
            abort_if($current->id !== $preview->current_roster_id || $following->id !== $preview->following_roster_id
                || $current->version !== $preview->current_version || $following->version !== $preview->following_version, 409, 'Datele graficelor s-au schimbat după previzualizare.');

            $currentSnapshot = $this->snapshotWithAssignments($month, $current);
            $this->setAssignment($currentSnapshot, $preview->place_key, $preview->current_employee_id);

            $followingBoundary = $this->boundaryContext($followingMonth);
            $followingBoundary['before'] = ['state' => 'complete', 'assignments' => $this->boundaryAssignments($currentSnapshot)];
            $followingSnapshot = $this->snapshots->build($followingMonth, $this->preservedAssignments($following), $followingBoundary, $this->allAssignments($following), false);
            $proposal = json_decode($preview->following_assignments, true, flags: JSON_THROW_ON_ERROR);
            $proposed = collect($proposal)->keyBy('place_id');
            foreach ($followingSnapshot['occurrences'] as &$occurrence) {
                foreach ($occurrence['staffing_places'] as &$place) {
                    if (! empty($place['replaced_by_place_id'])) {
                        continue;
                    }
                    $place['assigned_employee_id'] = $proposed->get((string) $place['place_id'])['employee_id'] ?? null;
                }
                unset($place);
            }
            unset($occurrence);
            $followingValidation = $this->validator->validate($followingSnapshot);
            abort_unless($followingValidation->isValid(), 409, 'Graficul următor nu mai respectă regulile.');
            $currentSnapshot['boundary_context']['after'] = ['state' => 'complete', 'assignments' => $this->boundaryAssignments($followingSnapshot)];
            $currentValidation = $this->validator->validate($currentSnapshot);
            abort_unless($currentValidation->isValid(), 409, 'Graficul curent nu mai respectă regulile.');

            $currentAssignment = $current->assignments()->with('occurrence.version')->where('place_key', $preview->place_key)->firstOrFail();
            abort_if($this->hasStarted($currentAssignment, Carbon::now('Europe/Bucharest')), 409, 'Tura a început și nu mai poate fi modificată.');
            $this->recordHistory($current, $currentAssignment, $preview->current_employee_id, $actor, 'Aprobare rezolvare conflict lunară');
            $currentAssignment->fill(['employee_id' => $preview->current_employee_id, 'source' => 'manual'])->save();
            $oldFollowing = $following->assignments()->get()->keyBy('place_key');
            foreach ($proposal as $assignment) {
                $row = $oldFollowing->get($assignment['place_id']);
                abort_if($row === null, 409, 'Locul de personal al lunii următoare s-a schimbat.');
                if ($row->employee_id === $assignment['employee_id']) {
                    continue;
                }
                abort_if($this->hasStarted($row->loadMissing('occurrence.version'), Carbon::now('Europe/Bucharest')), 409, 'Tura a început și nu mai poate fi modificată.');
                $this->recordHistory($following, $row, $assignment['employee_id'], $actor, 'Aprobare rezolvare conflict lunară');
                $row->fill(['employee_id' => $assignment['employee_id'], 'source' => 'manual'])->save();
            }
            $current->increment('version');
            $following->increment('version');
            DB::table('roster_conflict_previews')->where('token', $token)->update(['resolved_at' => now()]);
            $this->refreshRunFindings($current, $currentValidation);
            $this->refreshRunFindings($following, $followingValidation);
            $nextMonth = Carbon::createFromFormat('!Y-m', $followingMonth)->addMonth()->format('Y-m');
            $this->cutoff->invalidateDraft($followingMonth);

            return ['current' => $this->read($month), 'following' => $this->read($followingMonth)];
        }, 3);
    }

    private function lockRoster(string $month): MonthlyRoster
    {
        app(PayrollReportService::class)->assertSourcesWritable($month);
        $this->cutoff->lockMonth($month);

        return MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->lockForUpdate()->firstOrFail()->load('runs');
    }

    private function lockEmployees(): void
    {
        DB::table('employees')->orderBy('id')->lockForUpdate()->get();
    }

    private function assertOpen(string $month): void
    {
        abort_unless($this->cutoff->isOpen($month), 409, 'Perioada de modificare a graficului s-a încheiat.');
    }

    private function hasStarted(RosterAssignment $assignment, Carbon $now): bool
    {
        $occurrence = $assignment->occurrence;
        $startsAt = Carbon::createFromFormat('!Y-m-d H:i:s', $occurrence->roster_date->toDateString().' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');

        return $startsAt->lte($now);
    }

    /** @return array<string, mixed> */
    private function snapshotWithAssignments(string $month, MonthlyRoster $roster): array
    {
        $rows = $roster->assignments()->get();
        $assignments = $rows->where('is_overage', false)->map(fn (RosterAssignment $assignment): array => ['place_id' => $assignment->place_key, 'employee_id' => $assignment->employee_id])->filter(fn (array $row): bool => $row['employee_id'] !== null)->values()->all();
        $snapshot = $this->snapshots->build($month, $assignments, $this->boundaryContext($month), createMissingOccurrences: false, persistedPlaceIds: $rows->where('is_overage', false)->pluck('place_key')->all());
        foreach ($rows->where('is_overage', true)->whereNotNull('employee_id') as $assignment) {
            foreach ($snapshot['occurrences'] as &$occurrence) {
                if ((int) $occurrence['occurrence_id'] !== (int) $assignment->shift_occurrence_id) {
                    continue;
                }
                $template = collect($occurrence['staffing_places'])->first(fn (array $place): bool => (string) $place['requirement_id'] === (string) $this->overageRequirementId($assignment));
                if ($template === null) {
                    continue;
                }
                $template['place_id'] = $assignment->place_key;
                $template['assigned_employee_id'] = (int) $assignment->employee_id;
                $template['manual_overage'] = true;
                $occurrence['staffing_places'][] = $template;
            }
            unset($occurrence);
        }

        return $snapshot;
    }

    /** Persist the same employee and shift when a legacy place is normalized. */
    private function normalizeStoredPlaces(string $month, MonthlyRoster $roster, User $actor, ?int $occurrenceId = null): void
    {
        $snapshot = $this->snapshotWithAssignments($month, $roster);
        $rows = $roster->assignments()->get();
        foreach ($snapshot['occurrences'] as $occurrence) {
            if ($occurrenceId !== null && (int) $occurrence['occurrence_id'] !== $occurrenceId) {
                continue;
            }
            foreach ($occurrence['staffing_places'] as $place) {
                if (($place['assigned_employee_id'] ?? null) === null || ! empty($place['manual_overage'])) {
                    continue;
                }
                $original = $rows->first(fn (RosterAssignment $row): bool => (int) $row->shift_occurrence_id === (int) $occurrence['occurrence_id'] && (int) $row->employee_id === (int) $place['assigned_employee_id']);
                if ($original === null || $original->place_key === (string) $place['place_id']) {
                    continue;
                }
                $target = $roster->assignments()->where('place_key', (string) $place['place_id'])->first();
                abort_if($target?->employee_id !== null, 409, 'Locul de personal este deja ocupat.');
                $this->recordHistory($roster, $original, null, $actor, 'Reconciliere loc de personal', $original->source);
                if ($target !== null) {
                    $target->delete();
                }
                $original->place_key = (string) $place['place_id'];
                $original->save();
                $this->recordHistory($roster, (object) ['shift_occurrence_id' => $occurrence['occurrence_id'], 'place_key' => $original->place_key, 'employee_id' => null, 'source_label' => $original->source_label], (int) $original->employee_id, $actor, 'Reconciliere loc de personal', $original->source);
            }
        }
    }

    private function snapshotForState(string $month, array $state): array
    {
        $rows = collect($state['assignments'] ?? []);
        $configured = $rows->filter(fn (array $row): bool => empty($row['is_overage']) && ($row['employee_id'] ?? null) !== null)
            ->map(fn (array $row): array => ['place_id' => $row['place_key'], 'employee_id' => $row['employee_id']])->values()->all();
        $snapshot = $this->snapshots->build($month, $configured, $this->boundaryContext($month), createMissingOccurrences: false, planningInputs: $state['inputs'] ?? []);
        foreach ($rows->filter(fn (array $row): bool => ! empty($row['is_overage']) && ($row['employee_id'] ?? null) !== null) as $row) {
            foreach ($snapshot['occurrences'] as &$occurrence) {
                if ((int) $occurrence['occurrence_id'] !== (int) $row['occurrence_id']) {
                    continue;
                }
                $template = collect($occurrence['staffing_places'])->first(fn (array $place): bool => (string) $place['requirement_id'] === (string) ($row['overage_requirement_id'] ?? ''));
                if ($template === null) {
                    continue;
                }
                $template['place_id'] = $row['place_key'];
                $template['assigned_employee_id'] = (int) $row['employee_id'];
                $template['manual_overage'] = true;
                $occurrence['staffing_places'][] = $template;
            }
            unset($occurrence);
        }

        return $snapshot;
    }

    private function reconcileRevisionOverages(string $month, array $state): array
    {
        foreach (array_values($state['assignments']) as $overage) {
            if (empty($overage['is_overage']) || ($overage['employee_id'] ?? null) === null) {
                continue;
            }
            $snapshot = $this->snapshotForState($month, $state);
            $occurrence = collect($snapshot['occurrences'])->firstWhere('occurrence_id', (int) $overage['occurrence_id']);
            if ($occurrence === null) {
                continue;
            }
            $place = $this->manualCandidatePlaces($snapshot, $occurrence, (int) $overage['employee_id'])->first(fn (array $candidate): bool => ($candidate['assigned_employee_id'] ?? null) === null && ! collect($state['assignments'])->contains(fn (array $row): bool => $row['place_key'] === (string) $candidate['place_id'] && ($row['employee_id'] ?? null) !== null));
            if ($place === null) {
                continue;
            }
            $state['assignments'] = array_values(array_filter($state['assignments'], fn (array $row): bool => $row['place_key'] !== $overage['place_key'] && $row['place_key'] !== (string) $place['place_id']));
            $state['assignments'][] = [
                'occurrence_id' => (int) $overage['occurrence_id'], 'place_key' => (string) $place['place_id'], 'employee_id' => (int) $overage['employee_id'],
                'source' => 'manual', 'source_label' => $overage['source_label'] ?? null, 'is_overage' => false, 'overage_requirement_id' => null,
            ];
        }

        return $state;
    }

    private function revisionResponse(string $month, MonthlyRoster $roster, object $revision, array $state): array
    {
        $snapshot = $this->snapshotForState($month, $state);
        $validation = $this->validator->validate($snapshot);
        $vacancies = $this->decorateVacancies($roster, $validation->shortages);
        $findings = $this->serializeFindings($validation);

        return [
            'id' => (int) $revision->id,
            'base_version' => (int) $revision->base_version,
            'assignments' => $state['assignments'],
            'inputs' => $state['inputs'],
            'vacancies' => $vacancies,
            'monthly_scheduled_hours' => (object) $validation->monthlyScheduledHours,
            'premium_attainment' => (object) $this->premiumAttainment($snapshot, $month),
            'vacancies_fingerprint' => hash('sha256', json_encode($vacancies, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'warnings_fingerprint' => $this->warningsFingerprint($this->publicationWarnings($findings)),
            'findings' => $findings,
        ];
    }

    /** Prefer a vacant designated place when the qualified substitute is eligible. */
    private function manualCandidatePlaces(array $snapshot, array $occurrence, int $employeeId): Collection
    {
        $employee = collect($snapshot['employees'])->firstWhere('employee_id', $employeeId);
        $role = $employee['professional_role_code'] ?? null;
        $qualifications = $employee['qualification_codes'] ?? [];
        $date = $occurrence['roster_date'];
        $eligible = collect($occurrence['staffing_places'])->filter(function (array $place) use ($snapshot, $occurrence, $role, $qualifications, $date): bool {
            if (! empty($place['replaced_by_place_id']) || ! empty($place['manual_overage'])
                || ! in_array($role, $place['eligible_role_codes'] ?? [], true)
                || array_diff($place['required_qualification_codes'] ?? [], $qualifications) !== []) {
                return false;
            }
            if (($place['substitute_role_code'] ?? null) !== $role) {
                return true;
            }
            if (! in_array($place['substitute_qualification_code'], $qualifications, true)) {
                return false;
            }
            $designatedId = $place['designated_employee_id'] ?? null;
            $designated = collect($snapshot['employees'])->firstWhere('employee_id', $designatedId);
            if ($designated === null) {
                return false;
            }
            if (collect($designated['planning_marks'])->contains(fn (array $mark): bool => $mark['date'] === $date && in_array($mark['mark'], ['C', 'L', 'E'], true))) {
                return true;
            }

            return collect($snapshot['occurrences'])->contains(fn (array $other): bool => $other['roster_date'] === $date
                && $other['shift_code'] !== $occurrence['shift_code'] && collect($other['staffing_places'])->contains(fn (array $slot): bool => (int) ($slot['assigned_employee_id'] ?? 0) === (int) $designatedId));
        });

        return $eligible->sortBy(fn (array $place): int => ($place['substitute_role_code'] ?? null) === $role && ($place['assigned_employee_id'] ?? null) === null
            ? 0 : (($place['role_code'] ?? null) === $role ? 1 : 2))->values();
    }

    private function employeeRoleCode(int $employeeId): ?string
    {
        return DB::table('employees')->join('professional_roles', 'professional_roles.id', '=', 'employees.professional_role_id')->where('employees.id', $employeeId)->value('professional_roles.code');
    }

    private function employeeHasQualification(int $employeeId, string $code): bool
    {
        return DB::table('employee_qualifications')->join('qualifications', 'qualifications.id', '=', 'employee_qualifications.qualification_id')->where('employee_qualifications.employee_id', $employeeId)->where('qualifications.code', $code)->exists();
    }

    private function overageRequirementId(RosterAssignment $assignment): ?string
    {
        return $assignment->overage_requirement_id === null ? null : (string) $assignment->overage_requirement_id;
    }

    private function reconcileOverages(MonthlyRoster $roster, User $actor): void
    {
        $overages = $roster->assignments()->where('is_overage', true)->whereNotNull('employee_id')->with('occurrence')->orderBy('id')->get();
        foreach ($overages as $overage) {
            $snapshot = $this->snapshotWithAssignments($roster->roster_month->format('Y-m'), $roster);
            $occurrence = collect($snapshot['occurrences'])->firstWhere('occurrence_id', (int) $overage->shift_occurrence_id);
            if ($occurrence === null) {
                continue;
            }
            $target = $this->manualCandidatePlaces($snapshot, $occurrence, (int) $overage->employee_id)->first(fn (array $place): bool => ($place['assigned_employee_id'] ?? null) === null && ! $roster->assignments()->where('place_key', (string) $place['place_id'])->whereNotNull('employee_id')->exists());
            if ($target === null) {
                continue;
            }
            $configured = $roster->assignments()->where('place_key', (string) $target['place_id'])->first();
            if ($configured === null) {
                $configured = $roster->assignments()->create(['shift_occurrence_id' => $overage->shift_occurrence_id, 'place_key' => (string) $target['place_id'], 'employee_id' => null, 'source' => 'generated']);
            }
            $this->recordHistory($roster, $configured, (int) $overage->employee_id, $actor, 'Reconciliere atribuire manuală excedentară', 'manual');
            $configured->fill(['employee_id' => $overage->employee_id, 'source' => 'manual', 'is_overage' => false])->save();
            $this->recordHistory($roster, $overage, null, $actor, 'Reconciliere atribuire manuală excedentară', 'manual');
            $overage->delete();
        }
    }

    private function prepareOveragesForGeneration(MonthlyRoster $roster, User $actor): void
    {
        $now = Carbon::now('Europe/Bucharest');
        $overages = $roster->assignments()->where('is_overage', true)->whereNotNull('employee_id')->with('occurrence.version')->orderBy('id')->get();
        foreach ($overages as $overage) {
            $places = DB::table('shift_occurrence_places')
                ->where('shift_occurrence_id', $overage->shift_occurrence_id)
                ->where('shift_staffing_requirement_id', $this->overageRequirementId($overage))
                ->orderBy('place_number')->get();
            $target = null;
            foreach ($places as $place) {
                $assignment = $roster->assignments()->where('place_key', (string) $place->id)->first();
                if ($assignment === null || $assignment->employee_id === null) {
                    $target = $assignment ?? $roster->assignments()->create([
                        'shift_occurrence_id' => $overage->shift_occurrence_id,
                        'place_key' => (string) $place->id,
                        'employee_id' => null,
                        'source' => 'generated',
                    ]);
                    break;
                }
                if (! in_array($assignment->source, ['generated', 'preserved'], true) || $this->hasStarted($assignment->loadMissing('occurrence.version'), $now)) {
                    continue;
                }
                $this->recordHistory($roster, $assignment, null, $actor, 'Regenerare pentru reconcilierea atribuirii excedentare', 'generated');
                $assignment->fill(['employee_id' => null, 'source' => 'generated'])->save();
                $target = $assignment;
                break;
            }
            abort_if($target === null, 409, 'Atribuirile protejate depășesc numărul de locuri configurat pentru această tură.');

            $this->recordHistory($roster, $target, (int) $overage->employee_id, $actor, 'Reconciliere atribuire manuală excedentară', 'manual');
            $target->fill(['employee_id' => $overage->employee_id, 'source' => 'manual', 'is_overage' => false, 'overage_requirement_id' => null])->save();
            $this->recordHistory($roster, $overage, null, $actor, 'Reconciliere atribuire manuală excedentară', 'manual');
            $overage->delete();
        }
    }

    private function manualState(MonthlyRoster $roster, string $month): array
    {
        return [
            'assignments' => $roster->assignments()->get()->map(fn (RosterAssignment $row): array => [
                'occurrence_id' => (int) $row->shift_occurrence_id, 'place_key' => $row->place_key,
                'employee_id' => $row->employee_id === null ? null : (int) $row->employee_id,
                'source' => $row->source, 'source_label' => $row->source_label, 'is_overage' => (bool) $row->is_overage,
                'overage_requirement_id' => $row->overage_requirement_id === null ? null : (int) $row->overage_requirement_id,
            ])->all(),
            'inputs' => DB::table('roster_inputs')->whereBetween('roster_date', [$month.'-01', Carbon::parse($month.'-01')->endOfMonth()->toDateString()])->get()->map(fn ($row): array => ['employee_id' => (int) $row->employee_id, 'date' => $row->roster_date, 'mark' => $row->mark])->all(),
        ];
    }

    private function recordManualAction(MonthlyRoster $roster, ?int $revisionId, User $actor, array $before, array $after): void
    {
        DB::table('roster_manual_actions')->insert([
            'monthly_roster_id' => $roster->id, 'revision_id' => $revisionId, 'actor_id' => $actor->id,
            'before_state' => json_encode($before, JSON_THROW_ON_ERROR), 'after_state' => json_encode($after, JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function specificValidationMessage(RosterValidationResult $validation): string
    {
        $code = $validation->hardViolations[0]->code ?? null;

        return match ($code) {
            RosterRuleCode::ROLE_MISMATCH => 'Angajatul nu este eligibil pentru această tură.',
            RosterRuleCode::QUALIFICATION_MISSING => 'Angajatul nu deține calificarea necesară pentru această tură.',
            RosterRuleCode::DESIGNATED_EMPLOYEE_REQUIRED => 'Tura necesită angajatul desemnat sau un înlocuitor eligibil.',
            RosterRuleCode::HARD_MARK => 'Angajatul are un marcaj de indisponibilitate pentru această dată.',
            RosterRuleCode::SAME_ROSTER_DATE => 'Angajatul este deja repartizat într-o altă tură în aceeași zi.',
            RosterRuleCode::OVERLAP => 'Tura se suprapune cu o altă atribuire a angajatului.',
            RosterRuleCode::MINIMUM_REST => 'Tura nu respectă repausul minim obligatoriu.',
            RosterRuleCode::CONSECUTIVE_WORKDAYS, RosterRuleCode::REST_AFTER_FIFTH_DAY => 'Tura depășește limita de zile consecutive sau repausul obligatoriu.',
            RosterRuleCode::WEEKLY_CAP, RosterRuleCode::MONTHLY_CAP => 'Tura depășește limita de ore aplicabilă angajatului.',
            default => 'Atribuirea încalcă regulile de planificare.',
        };
    }

    private function restoreManualState(MonthlyRoster $roster, string $month, array $state, User $actor): void
    {
        $existing = $roster->assignments()->get()->keyBy('place_key');
        $desired = collect($state['assignments'] ?? [])->keyBy('place_key');
        foreach ($existing as $key => $row) {
            if ($desired->has($key)) {
                continue;
            }
            if ($row->employee_id !== null) {
                $this->recordHistory($roster, $row, null, $actor, 'Anulare modificare manuală', $row->source);
            }
            $row->delete();
        }
        foreach ($state['assignments'] ?? [] as $row) {
            $values = [
                'shift_occurrence_id' => $row['occurrence_id'], 'employee_id' => $row['employee_id'], 'source' => $row['source'],
                'source_label' => $row['source_label'] ?? null, 'is_overage' => $row['is_overage'] ?? false,
                'overage_requirement_id' => $row['overage_requirement_id'] ?? null,
            ];
            $current = $existing->get($row['place_key']);
            if ($current !== null) {
                if ($current->employee_id !== ($row['employee_id'] ?? null)) {
                    $this->recordHistory($roster, $current, $row['employee_id'] ?? null, $actor, 'Anulare modificare manuală', $row['source']);
                }
                $current->fill($values)->save();
            } else {
                $roster->assignments()->create($values + ['place_key' => $row['place_key']]);
            }
            if ($current === null && ($row['employee_id'] ?? null) !== null) {
                DB::table('roster_assignment_history')->insert([
                    'monthly_roster_id' => $roster->id, 'shift_occurrence_id' => $row['occurrence_id'], 'place_key' => $row['place_key'],
                    'previous_employee_id' => null, 'current_employee_id' => $row['employee_id'], 'changed_by_user_id' => $actor->id,
                    'source' => $row['source'], 'source_label' => $row['source_label'] ?? null, 'reason' => 'Anulare modificare manuală', 'created_at' => now(),
                ]);
            }
        }
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();
        DB::table('roster_inputs')->whereBetween('roster_date', [$start, $end])->delete();
        if (($state['inputs'] ?? []) !== []) {
            $timestamp = now();
            DB::table('roster_inputs')->insert(array_map(fn (array $row): array => [
                'employee_id' => $row['employee_id'], 'roster_date' => $row['date'], 'mark' => $row['mark'], 'created_at' => $timestamp, 'updated_at' => $timestamp,
            ], $state['inputs']));
        }
    }

    /** @param array<string, mixed> $snapshot */
    private function setAssignment(array &$snapshot, string $placeId, ?int $employeeId): void
    {
        $found = false;
        foreach ($snapshot['occurrences'] as &$occurrence) {
            foreach ($occurrence['staffing_places'] as &$place) {
                if ((string) $place['place_id'] === $placeId && empty($place['replaced_by_place_id'])) {
                    $place['assigned_employee_id'] = $employeeId;
                    $found = true;
                }
            }
            unset($place);
        }
        unset($occurrence);
        abort_unless($found, 422, 'Locul de personal nu aparține graficului selectat.');
    }

    /** @param array<string, mixed> $snapshot @return array<int, array<string, mixed>> */
    private function boundaryAssignments(array $snapshot): array
    {
        $rows = [];
        foreach ($snapshot['occurrences'] as $occurrence) {
            foreach ($occurrence['staffing_places'] as $place) {
                if (! empty($place['replaced_by_place_id']) || ($place['assigned_employee_id'] ?? null) === null) {
                    continue;
                }
                $rows[] = [
                    'employee_id' => (int) $place['assigned_employee_id'],
                    'occurrence_id' => (int) $occurrence['occurrence_id'],
                    'roster_date' => $occurrence['roster_date'],
                    'starts_at' => $occurrence['starts_at'],
                    'ends_at' => $occurrence['ends_at'],
                    'configured_duration_hours' => (int) $occurrence['configured_duration_hours'],
                    'is_night' => (bool) $occurrence['is_night'],
                    'scheduled_start_local' => $occurrence['scheduled_start_local'],
                    'scheduled_end_local' => $occurrence['scheduled_end_local'],
                    'place_id' => $place['place_id'],
                ];
            }
        }

        return $rows;
    }

    /** @param array<string, mixed> $snapshot @return array<int, array<string, mixed>> */
    private function assignmentRows(array $snapshot): array
    {
        $rows = [];
        foreach ($snapshot['occurrences'] as $occurrence) {
            foreach ($occurrence['staffing_places'] as $place) {
                if (empty($place['replaced_by_place_id'])) {
                    $rows[] = ['occurrence_id' => (int) $occurrence['occurrence_id'], 'place_id' => (string) $place['place_id'], 'employee_id' => $place['assigned_employee_id'] === null ? null : (int) $place['assigned_employee_id']];
                }
            }
        }

        return $rows;
    }

    /** @return array<int, array{place_id: string, employee_id: int}> */
    private function preservedAssignments(MonthlyRoster $roster): array
    {
        $now = Carbon::now('Europe/Bucharest');
        $warnings = $roster->findings['warnings'] ?? [];

        return $roster->assignments()->with('occurrence.version')->get()
            ->filter(fn (RosterAssignment $assignment): bool => $assignment->employee_id !== null
                && (in_array($assignment->source, ['manual', 'imported'], true) || $this->hasStarted($assignment, $now)))
            ->map(function (RosterAssignment $assignment) use ($warnings): array {
                $assignmentWarnings = array_values(array_filter($warnings, fn (array $warning): bool => ($warning['place_id'] ?? null) === $assignment->place_key
                    && (int) ($warning['employee_id'] ?? 0) === (int) $assignment->employee_id));
                $manual = $assignment->source === 'manual';
                $weekHours = [];
                foreach ($assignmentWarnings as $warning) {
                    if ($manual && ($warning['code'] ?? null) === RosterRuleCode::WEEKLY_CAP) {
                        $weekHours[(string) ($warning['details']['week'] ?? '')] = (float) ($warning['details']['hours'] ?? 48);
                    }
                }

                return [
                    'place_id' => $assignment->place_key,
                    'employee_id' => (int) $assignment->employee_id,
                    'roster_date' => $assignment->occurrence->roster_date->toDateString(),
                    'manual_exception_codes' => $manual ? array_values(array_unique(array_column($assignmentWarnings, 'code'))) : [],
                    // This is a JSON object keyed by week. PHP encodes an empty
                    // array as [], which the solver cannot read as a mapping.
                    'weekly_exception_hours' => (object) $weekHours,
                ];
            })
            ->values()->all();
    }

    /** @return array<int, array{place_id: string, employee_id: int}> */
    private function allAssignments(MonthlyRoster $roster): array
    {
        return $roster->assignments()->whereNotNull('employee_id')->get()
            ->map(fn (RosterAssignment $assignment): array => ['place_id' => $assignment->place_key, 'employee_id' => (int) $assignment->employee_id])
            ->values()->all();
    }

    private function recordHistory(MonthlyRoster $roster, object $assignment, ?int $employeeId, User $actor, string $reason, string $source = 'manual'): void
    {
        DB::table('roster_assignment_history')->insert([
            'monthly_roster_id' => $roster->id,
            'shift_occurrence_id' => $assignment->shift_occurrence_id,
            'place_key' => $assignment->place_key,
            'previous_employee_id' => $assignment->employee_id,
            'current_employee_id' => $employeeId,
            'changed_by_user_id' => $actor->id,
            'source' => $source,
            'source_label' => $assignment->source_label ?? null,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function refreshRunFindings(MonthlyRoster $roster, RosterValidationResult $validation): void
    {
        $old = collect($roster->vacancies ?? [])->keyBy('place_id');
        $roster->vacancies = array_map(fn (RosterFinding $finding): array => [
            'place_id' => $finding->placeId,
            'finding_code' => $finding->code,
            'explanation' => $old->get($finding->placeId)['explanation'] ?? 'Locul de personal nu este acoperit.',
        ], $validation->shortages);
        $auditEvents = $roster->findings['audit_events'] ?? [];
        $findings = $this->serializeFindings($validation);
        $findings['audit_events'] = $auditEvents;
        $roster->findings = $findings;
        $roster->save();
    }

    /** @return array<string, mixed> */
    private function boundaryContext(string $month): array
    {
        $target = Carbon::createFromFormat('!Y-m', $month);
        $beforeMonth = $target->copy()->subMonth()->format('Y-m');
        $afterMonth = $target->copy()->addMonth()->format('Y-m');

        return [
            'before' => $this->boundarySide($beforeMonth),
            'after' => $this->boundarySide($afterMonth),
        ];
    }

    /** @return array<int, float> */
    private function scheduledHoursForMonth(MonthlyRoster $roster, string $month): array
    {
        $roster->loadMissing('assignments.occurrence.version');
        $assignments = $roster->assignments
            ->filter(fn (RosterAssignment $assignment): bool => $assignment->employee_id !== null)
            ->map(fn (RosterAssignment $assignment): array => $this->scheduledAssignment($assignment))
            ->values()->all();
        $boundary = $this->boundaryContext($month);
        foreach (['before', 'after'] as $side) {
            array_push($assignments, ...($boundary[$side]['assignments'] ?? []));
        }

        return $this->hourAllocator->monthlyTotals($assignments, $month);
    }

    /** @return array<int, array<string, mixed>> */
    private function decorateVacancies(MonthlyRoster $roster, ?array $shortages = null): array
    {
        $roster->loadMissing('assignments.occurrence.definition', 'assignments.occurrence.version', 'assignments.occurrence.places.requirement.professionalRole');
        $assignments = $roster->assignments->keyBy('place_key');
        $storedVacancies = collect($roster->vacancies ?? [])->keyBy('place_id');
        $vacancies = $shortages === null ? ($roster->vacancies ?? []) : array_map(fn (RosterFinding $finding): array => [
            'place_id' => $finding->placeId,
            'finding_code' => $finding->code,
            'explanation' => $storedVacancies->get($finding->placeId)['explanation'] ?? 'Locul de personal nu este acoperit.',
        ], $shortages);

        return array_map(function (array $vacancy) use ($assignments): array {
            $placeKey = (string) ($vacancy['place_id'] ?? '');
            $assignment = $assignments->get($placeKey);
            $fallback = preg_match('/^fallback-(\d+)$/', $placeKey, $fallbackMatch) === 1;
            $placeId = $fallback ? $fallbackMatch[1] : $placeKey;
            $place = $assignment?->occurrence?->places->first(fn ($item): bool => (string) $item->id === $placeId);
            if ($place === null && ctype_digit($placeId)) {
                $place = ShiftOccurrencePlace::query()->with(['occurrence.definition', 'occurrence.version', 'requirement.professionalRole'])->find((int) $placeId);
            }
            $occurrence = $assignment?->occurrence ?? $place?->occurrence;
            if ($occurrence === null) {
                return $vacancy;
            }
            $roleCode = $fallback ? StaffingRole::CARE_ROLE : $place?->requirement?->professionalRole?->code;
            $roleName = $fallback
                ? StaffingRole::label(StaffingRole::CARE_ROLE, 'Infirmier')
                : ($place?->requirement?->professionalRole?->name);
            $version = $occurrence->version;

            return array_merge($vacancy, [
                'occurrence_id' => (int) $occurrence->id,
                'date' => $occurrence->roster_date->toDateString(),
                'shift_code' => $occurrence->definition->code,
                'shift_name' => $occurrence->definition->name ?: $occurrence->definition->code,
                'starts_local' => substr((string) $version->starts_local, 0, 8),
                'ends_local' => substr((string) $version->ends_local, 0, 8),
                'role_code' => $roleCode,
                'role_name' => $roleName === null ? null : StaffingRole::label((string) $roleCode, $roleName),
            ]);
        }, $vacancies);
    }

    /** @return array<string, mixed> */
    private function scheduledAssignment(RosterAssignment $assignment): array
    {
        $occurrence = $assignment->occurrence;
        $version = $occurrence->version;
        $date = $occurrence->roster_date->toDateString();
        $start = Carbon::createFromFormat('!Y-m-d H:i:s', $date.' '.substr((string) $version->starts_local, 0, 8), 'Europe/Bucharest');
        $endDate = $version->ends_next_day ? $start->copy()->addDay()->toDateString() : $date;
        $end = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate.' '.substr((string) $version->ends_local, 0, 8), 'Europe/Bucharest');

        return [
            'employee_id' => (int) $assignment->employee_id,
            'scheduled_start_local' => $start->format('Y-m-d\TH:i:s'),
            'scheduled_end_local' => $end->format('Y-m-d\TH:i:s'),
            'configured_duration_hours' => $version->day_class === 'weekday' ? 8 : 12,
        ];
    }

    /** @return array{state: string, assignments: array<int, array<string, mixed>>} */
    private function boundarySide(string $month): array
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->first();
        if ($roster === null || $roster->status === 'empty' || $roster->is_stale) {
            return ['state' => 'unavailable', 'assignments' => []];
        }
        $assignments = $roster->assignments()->whereNotNull('employee_id')->with('occurrence.version')->get();
        $rows = $assignments->map(function (RosterAssignment $assignment): array {
            $occurrence = $assignment->occurrence;
            $version = $occurrence->version;
            $date = $occurrence->roster_date->toDateString();
            $start = Carbon::createFromFormat('!Y-m-d H:i:s', $date.' '.substr((string) $version->starts_local, 0, 8), 'Europe/Bucharest');
            $endDate = $version->ends_next_day ? $start->copy()->addDay()->toDateString() : $date;
            $end = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate.' '.substr((string) $version->ends_local, 0, 8), 'Europe/Bucharest');

            return [
                'employee_id' => (int) $assignment->employee_id,
                'occurrence_id' => (int) $occurrence->id,
                'roster_date' => $date,
                'starts_at' => $start->toIso8601String(),
                'ends_at' => $end->toIso8601String(),
                'configured_duration_hours' => $version->day_class === 'weekday' ? 8 : 12,
                'is_night' => (bool) $version->is_night,
                'scheduled_start_local' => $start->format('Y-m-d\TH:i:s'),
                'scheduled_end_local' => $end->format('Y-m-d\TH:i:s'),
                'place_id' => $assignment->place_key,
            ];
        })->values()->all();

        return ['state' => 'complete', 'assignments' => $rows];
    }

    /** @param array<string, mixed> $snapshot */
    private function fingerprint(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param array<string, mixed> $snapshot */
    private function requestFingerprint(array $snapshot): string
    {
        return app(SolverRequestFactory::class)->make($snapshot)['input_fingerprint'];
    }

    /** @param array<string, mixed> $snapshot */
    private function persistAssignments(MonthlyRoster $roster, array $snapshot, User $actor): void
    {
        $prior = $roster->assignments()->get()->keyBy('place_key');
        $seen = [];
        foreach ($snapshot['occurrences'] as $occurrence) {
            foreach ($occurrence['staffing_places'] as $place) {
                if (! empty($place['replaced_by_place_id'])) {
                    continue;
                }
                $key = (string) $place['place_id'];
                $seen[$key] = true;
                $old = $prior->get($key);
                $employeeId = $place['assigned_employee_id'] === null ? null : (int) $place['assigned_employee_id'];
                $source = in_array($old?->source, ['manual', 'imported'], true) ? $old->source : (($old?->employee_id !== null && $old?->employee_id === $employeeId) ? 'preserved' : 'generated');
                if (in_array($old?->source, ['manual', 'imported'], true)) {
                    $employeeId = $old->employee_id;
                    $source = $old->source;
                }
                if (($old?->id === null && $employeeId !== null) || ($old?->id !== null && $old->employee_id !== $employeeId)) {
                    $this->recordHistory($roster, (object) [
                        'shift_occurrence_id' => $occurrence['occurrence_id'],
                        'place_key' => $key,
                        'employee_id' => $old?->employee_id,
                    ], $employeeId, $actor, 'Generare grafic', $source);
                }
                RosterAssignment::query()->updateOrCreate(
                    ['monthly_roster_id' => $roster->id, 'place_key' => $key],
                    ['shift_occurrence_id' => $occurrence['occurrence_id'], 'employee_id' => $employeeId, 'source' => $source],
                );
            }
        }
        $removed = $roster->assignments()->whereNotIn('place_key', array_keys($seen))->whereNotIn('source', ['manual', 'imported'])->get();
        foreach ($removed as $assignment) {
            if ($assignment->employee_id !== null) {
                $this->recordHistory($roster, $assignment, null, $actor, 'Eliminare loc din configurarea turei', 'generated');
            }
        }
        $roster->assignments()->whereNotIn('place_key', array_keys($seen))->whereNotIn('source', ['manual', 'imported'])->delete();
    }

    /** @return array<string, mixed> */
    private function serializeFindings(RosterValidationResult $validation): array
    {
        $serialize = fn (array $findings): array => array_map(fn (RosterFinding $finding): array => [
            'code' => $finding->code,
            'occurrence_id' => $finding->occurrenceId,
            'employee_id' => $finding->employeeId,
            'place_id' => $finding->placeId,
            'details' => $finding->details,
        ], $findings);

        return ['hard_violations' => $serialize($validation->hardViolations), 'warnings' => $serialize($validation->warnings), 'shortages' => $serialize($validation->shortages), 'preferences' => $serialize($validation->preferences), 'context_findings' => $serialize($validation->contextFindings)];
    }

    /** @return array<string, array<int, mixed>> */
    private function emptyFindings(): array
    {
        return ['hard_violations' => [], 'warnings' => [], 'shortages' => [], 'preferences' => [], 'context_findings' => [], 'audit_events' => []];
    }

    /** Scheduling limits and staffing counts need acknowledgement at publication, while invalid assignments remain blocking. */
    private function publicationWarningCodes(): array
    {
        return [
            RosterRuleCode::PLACE_COUNT_MISMATCH,
            RosterRuleCode::MINIMUM_REST, RosterRuleCode::CONSECUTIVE_WORKDAYS, RosterRuleCode::REST_AFTER_FIFTH_DAY,
            RosterRuleCode::CONSECUTIVE_NIGHTS, RosterRuleCode::MONTHLY_NIGHTS,
            RosterRuleCode::WEEKLY_CAP, RosterRuleCode::MONTHLY_CAP,
        ];
    }

    private function publicationIsValid(RosterValidationResult $validation): bool
    {
        foreach ($validation->hardViolations as $finding) {
            if (! in_array($finding->code, $this->publicationWarningCodes(), true)) {
                return false;
            }
        }

        return true;
    }

    private function publicationWarnings(array $findings): array
    {
        $warnings = $findings['warnings'];
        foreach ($findings['hard_violations'] as $finding) {
            if (in_array($finding['code'], $this->publicationWarningCodes(), true)) {
                $warnings[] = $finding;
            }
        }
        foreach ($findings['context_findings'] as $finding) {
            $warnings[] = $finding;
        }

        return $warnings;
    }

    private function assertNoClassifiedAbsence(int $employeeId, string $date): void
    {
        $blocked = DB::table('classified_absence_days')->join('classified_absences', 'classified_absences.id', '=', 'classified_absence_days.classified_absence_id')
            ->where('classified_absences.employee_id', $employeeId)->where('classified_absences.status', 'active')
            ->where('classified_absence_days.status', 'active')->whereDate('absence_date', $date)->exists();
        abort_if($blocked, 422, 'Angajatul are o absență clasificată activă la data acestei ture.');
    }

    public function assertPlanningMarkEntriesCompatible(array $entries): void
    {
        foreach ($entries as $entry) {
            $classification = DB::table('classified_absence_days as cad')->join('classified_absences as ca', 'ca.id', '=', 'cad.classified_absence_id')
                ->where('ca.employee_id', $entry['employee_id'])->where('ca.status', 'active')->where('cad.status', 'active')->whereDate('cad.absence_date', $entry['date'])->value('cad.classification');
            if ($classification !== null && ! ($classification === 'CO' && $entry['mark'] === 'C')) {
                abort(422, 'Marcajul manual intră în conflict cu absența clasificată activă.');
            }
        }
    }

    private function classifiedAbsencesForMonth(string $month, ?int $employeeId = null): array
    {
        $start = $month.'-01';
        $end = Carbon::parse($start, 'Europe/Bucharest')->endOfMonth()->toDateString();

        return DB::table('classified_absence_days as cad')->join('classified_absences as ca', 'ca.id', '=', 'cad.classified_absence_id')
            ->where('ca.status', 'active')->where('cad.status', 'active')->whereBetween('cad.absence_date', [$start, $end])
            ->when($employeeId !== null, fn ($query) => $query->where('ca.employee_id', $employeeId))
            ->orderBy('cad.absence_date')->orderBy('ca.employee_id')
            ->get(['ca.id', 'ca.employee_id', 'ca.version', 'cad.id as day_id', 'cad.absence_date', 'cad.classification', 'cad.version as day_version'])
            ->map(fn (object $row): array => ['id' => (int) $row->id, 'employee_id' => (int) $row->employee_id, 'date' => Carbon::parse($row->absence_date)->toDateString(), 'classification' => $row->classification, 'version' => (int) $row->version, 'day_id' => (int) $row->day_id, 'day_version' => (int) $row->day_version])->all();
    }

    /** @param array<string, mixed> $event */
    private function appendAuditEvent(MonthlyRoster $roster, array $event): void
    {
        $findings = $roster->findings ?? $this->emptyFindings();
        $findings['audit_events'] = array_values($findings['audit_events'] ?? []);
        $findings['audit_events'][] = $event;
        $roster->findings = $findings;
        $roster->save();
    }

    /** @param array<int, array<string, mixed>> $warnings */
    private function warningsFingerprint(array $warnings): string
    {
        $normalize = function (mixed $value) use (&$normalize): mixed {
            if (is_float($value) && floor($value) === $value) {
                return (int) $value;
            }
            if (! is_array($value)) {
                return $value;
            }
            foreach ($value as &$item) {
                $item = $normalize($item);
            }
            unset($item);
            if (! array_is_list($value)) {
                ksort($value);
            }

            return $value;
        };

        return hash('sha256', json_encode($normalize($warnings), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
