<?php

namespace App\Services;

use App\Models\MonthlyRoster;
use App\Models\RosterAssignment;
use App\Models\RosterGenerationRun;
use App\Models\ShiftOccurrence;
use App\Models\ShiftOccurrencePlace;
use App\Models\User;
use Illuminate\Support\Carbon;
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
            return ['month' => $month, 'status' => 'empty', 'stale' => false, 'version' => 0, 'assignments' => [], 'vacancies' => [], 'monthly_scheduled_hours' => (object) [], 'vacancies_fingerprint' => null, 'warnings_fingerprint' => null, 'findings' => $this->emptyFindings(), 'provenance' => null, 'source_provenance' => null, 'context_complete' => false];
        }
        $run = $roster->runs->first();
        $validation = $this->validator->validate($this->snapshotWithAssignments($month, $roster));
        $vacancies = $this->decorateVacancies($roster, $validation->shortages);
        $findings = $this->serializeFindings($validation);
        $findings['audit_events'] = $roster->findings['audit_events'] ?? [];
        $hours = $this->scheduledHoursForMonth($roster, $month);

        return [
            'month' => $month,
            'status' => $roster->status,
            'stale' => $roster->is_stale,
            'version' => (int) $roster->version,
            'assignments' => $roster->assignments->sortBy('place_key')->map(fn (RosterAssignment $assignment): array => [
                'occurrence_id' => (int) $assignment->shift_occurrence_id,
                'place_id' => $assignment->place_key,
                'employee_id' => $assignment->employee_id === null ? null : (int) $assignment->employee_id,
                'source' => $assignment->source,
                'source_label' => $assignment->source_label,
            ])->values()->all(),
            'vacancies' => $vacancies,
            'monthly_scheduled_hours' => (object) $hours,
            'vacancies_fingerprint' => $run === null ? null : hash('sha256', json_encode($vacancies, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'warnings_fingerprint' => $this->warningsFingerprint($roster->findings['warnings'] ?? []),
            'findings' => $findings,
            'provenance' => $run?->provenance ?? $roster->source_provenance,
            'source_provenance' => $roster->source_provenance,
            'context_complete' => $run?->context_complete ?? false,
        ];
    }

    /** @return array<string, mixed> */
    public function generate(string $month, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $actor): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status === 'published', 409, 'Un registru publicat nu poate fi regenerat.');
            $this->lockEmployees();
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
                abort(409, 'Datele registrului s-au schimbat în timpul generării. Reîncercați.');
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
                    'elapsed_ms' => $solver['elapsed_ms'],
                ],
            ]);
            $this->persistAssignments($roster, $result['snapshot'], $actor);
            $roster->fill(['status' => 'draft', 'is_stale' => false, 'input_fingerprint' => $solver['input_fingerprint'], 'vacancies' => $vacancies, 'findings' => $findings, 'version' => $roster->version + 1])->save();

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function correct(string $month, string $placeId, ?int $employeeId, User $actor, bool $confirmAvailability = false): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $placeId, $employeeId, $actor, $confirmAvailability): array {
            $roster = $this->lockRoster($month);
            $isCurrentMonth = $month === Carbon::now('Europe/Bucharest')->format('Y-m');
            abort_if(($roster->status !== 'draft' && ! ($roster->status === 'published' && $isCurrentMonth)) || $roster->is_stale, 409, 'Generați din nou registrul înainte de corectare.');
            $nextMonth = Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');
            abort_if(MonthlyRoster::query()->whereDate('roster_month', $nextMonth.'-01')->where('status', 'published')->exists(), 409, 'Următoarea lună publicată necesită previzualizarea și rezolvarea comună a conflictului.');
            $existing = $roster->assignments()->where('place_key', $placeId)->firstOrFail();
            $previousEmployeeId = $existing->employee_id;
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            $replacedMark = null;
            if ($employeeId !== null) {
                $occurrenceDate = $existing->occurrence->roster_date->toDateString();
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
            abort_unless($found, 422, 'Locul de personal nu aparține registrului selectat.');
            $validation = $this->validator->validate($snapshot);
            abort_unless($validation->isValid(), 422, 'Corectarea încalcă regulile registrului.');

            if ($replacedMark !== null) {
                DB::table('roster_inputs')->where('employee_id', $employeeId)->whereDate('roster_date', $occurrenceDate)->delete();
            }
            $existing->fill(['employee_id' => $employeeId, 'source' => 'manual'])->save();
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
            $this->cutoff->invalidateFollowingDraft($month);

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function clearGenerated(string $month, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $actor): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status !== 'draft' || $roster->is_stale || ! $roster->runs()->exists(), 409, 'Ștergerea este disponibilă doar pentru un registru generat, editabil și nepublicat.');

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
            $roster->fill(['version' => $roster->version + 1])->save();
            if ($cleared > 0) {
                $this->cutoff->invalidateFollowingDraft($month);
            }

            return $this->read($month);
        }, 3);
    }

    /** @return array<string, mixed> */
    public function publish(string $month, string $confirmedVacanciesFingerprint, string $confirmedWarningsFingerprint, User $actor): array
    {
        $this->assertOpen($month);

        return DB::transaction(function () use ($month, $confirmedVacanciesFingerprint, $confirmedWarningsFingerprint, $actor): array {
            $roster = $this->lockRoster($month);
            abort_if($roster->status !== 'draft' || $roster->is_stale, 409, 'Registrul trebuie generat din nou înainte de publicare.');
            $run = $roster->runs()->orderByDesc('run_number')->firstOrFail();
            $snapshot = $this->snapshotWithAssignments($month, $roster);
            $validation = $this->validator->validate($snapshot);
            $vacancies = $this->decorateVacancies($roster, $validation->shortages);
            $vacancyFingerprint = hash('sha256', json_encode($vacancies, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            abort_unless(hash_equals($vacancyFingerprint, $confirmedVacanciesFingerprint), 409, 'Lista locurilor neacoperite s-a modificat. Confirmați lista actuală.');
            abort_unless($validation->isValid(), 409, 'Registrul nu mai respectă regulile de planificare.');
            $warnings = $this->serializeFindings($validation)['warnings'];
            $warningsFingerprint = $this->warningsFingerprint($warnings);
            abort_unless(hash_equals($warningsFingerprint, $confirmedWarningsFingerprint), 409, 'Avertismentele registrului s-au modificat. Confirmați lista actuală.');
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
            abort_unless($following->status === 'published', 409, 'Luna următoare nu are un registru publicat.');
            abort_if($current->status === 'empty' || $current->is_stale, 409, 'Registrul curent trebuie generat înainte de previzualizare.');

            $currentSnapshot = $this->snapshotWithAssignments($month, $current);
            $this->setAssignment($currentSnapshot, $placeId, $employeeId);

            $followingBoundary = $this->boundaryContext($followingMonth);
            $followingBoundary['before'] = ['state' => 'complete', 'assignments' => $this->boundaryAssignments($currentSnapshot)];
            $preserved = $this->preservedAssignments($following);
            $followingSnapshot = $this->snapshots->build($followingMonth, $preserved, $followingBoundary, $this->allAssignments($following), false);
            $result = $this->optimization->optimize($followingSnapshot);
            $currentSnapshot['boundary_context']['after'] = ['state' => 'complete', 'assignments' => $this->boundaryAssignments($result['snapshot'])];
            $currentValidation = $this->validator->validate($currentSnapshot);
            abort_unless($currentValidation->isValid(), 422, 'Corectarea încalcă regulile registrului.');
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
                || $current->version !== $preview->current_version || $following->version !== $preview->following_version, 409, 'Datele registrelor s-au schimbat după previzualizare.');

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
            abort_unless($followingValidation->isValid(), 409, 'Registrul următor nu mai respectă regulile.');
            $currentSnapshot['boundary_context']['after'] = ['state' => 'complete', 'assignments' => $this->boundaryAssignments($followingSnapshot)];
            $currentValidation = $this->validator->validate($currentSnapshot);
            abort_unless($currentValidation->isValid(), 409, 'Registrul curent nu mai respectă regulile.');

            $currentAssignment = $current->assignments()->where('place_key', $preview->place_key)->firstOrFail();
            $this->recordHistory($current, $currentAssignment, $preview->current_employee_id, $actor, 'Aprobare rezolvare conflict lunară');
            $currentAssignment->fill(['employee_id' => $preview->current_employee_id, 'source' => 'manual'])->save();
            $oldFollowing = $following->assignments()->get()->keyBy('place_key');
            foreach ($proposal as $assignment) {
                $row = $oldFollowing->get($assignment['place_id']);
                abort_if($row === null, 409, 'Locul de personal al lunii următoare s-a schimbat.');
                if ($row->employee_id === $assignment['employee_id']) {
                    continue;
                }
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
        $this->cutoff->lockMonth($month);

        return MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->lockForUpdate()->firstOrFail()->load('runs');
    }

    private function lockEmployees(): void
    {
        DB::table('employees')->orderBy('id')->lockForUpdate()->get();
    }

    private function assertOpen(string $month): void
    {
        abort_unless($this->cutoff->isOpen($month), 409, 'Perioada de modificare a registrului s-a încheiat.');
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
        $assignments = $roster->assignments()->get()->map(fn (RosterAssignment $assignment): array => ['place_id' => $assignment->place_key, 'employee_id' => $assignment->employee_id])->filter(fn (array $row): bool => $row['employee_id'] !== null)->values()->all();

        return $this->snapshots->build($month, $assignments, $this->boundaryContext($month), createMissingOccurrences: false);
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
        abort_unless($found, 422, 'Locul de personal nu aparține registrului selectat.');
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
                    'weekly_exception_hours' => $weekHours,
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
                    ], $employeeId, $actor, 'Generare registru', $source);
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
