<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\RosterAssignment;
use App\Models\ShiftDefinition;
use App\Models\ShiftOccurrence;
use App\Models\ShiftOccurrencePlace;
use App\Services\RosterCutoff;
use App\Services\RosterSnapshotBuilder;
use App\Services\RosterValidationResult;
use App\Services\WholeRosterValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;

final class December2026RosterSeeder
{
    private const SHIFTS = [
        'S1' => 'weekday_morning',
        'S2' => 'weekday_afternoon',
        'S3' => 'weekday_night',
        'D12' => 'weekend_morning',
        'N12' => 'weekend_night',
    ];

    public function __construct(
        private readonly RosterCutoff $cutoff,
        private readonly RosterSnapshotBuilder $snapshots,
        private readonly WholeRosterValidator $validator,
    ) {}

    /** @param array<string, array{employee_id: int, professional_role_code: string}> $mapping
     * @return array{source_assignments: int, imported_assignments: int, planning_inputs: int, validation_findings: int, findings: array<string, array<int, array<string, mixed>>>}
     */
    public function seed(array $mapping, bool $replaceGeneratedDraft = false, bool $replaceImportedSource = false, ?array $previousSource = null): array
    {
        $source = $this->sourceData();
        $employees = $this->validateMapping($mapping, $source['employees']);

        return DB::transaction(function () use ($mapping, $employees, $source, $replaceGeneratedDraft, $replaceImportedSource, $previousSource): array {
            $month = $source['month'];
            $obsoleteImportedOccurrenceIds = [];
            $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->lockForUpdate()->first();
            if ($roster !== null && $roster->source_provenance === null) {
                if (! $replaceGeneratedDraft || $roster->status !== 'draft'
                    || $roster->assignments()->where('source', '<>', 'generated')->exists()
                    || DB::table('roster_assignment_history')->where('monthly_roster_id', $roster->id)->where('source', '<>', 'generated')->exists()) {
                    throw new RuntimeException('The December roster contains non-replaceable data; refusing to replace it.');
                }
                DB::table('roster_assignment_history')->where('monthly_roster_id', $roster->id)->where('source', 'generated')->delete();
                $roster->assignments()->delete();
                $roster->runs()->delete();
                DB::table('roster_inputs')->whereBetween('roster_date', [$month.'-01', $month.'-31'])->delete();
            } elseif ($roster !== null && $replaceImportedSource) {
                if ($previousSource !== null && (($previousSource['source_fingerprint'] ?? null) !== ($roster->source_provenance['source_fingerprint'] ?? null)
                    || ($previousSource['month'] ?? null) !== $month || ($previousSource['source'] ?? null) !== 'ROSTER.md'
                    || ! is_array($previousSource['employees'] ?? null) || array_diff_key($source['employees'], $previousSource['employees']) !== [] || array_diff_key($previousSource['employees'], $source['employees']) !== [])) {
                    throw new RuntimeException('The previous source must match the imported roster provenance.');
                }
                $this->assertReplaceableImportedSource($roster, $month, $previousSource ?? $source, $employees);
                $obsoleteImportedOccurrenceIds = $roster->assignments()->where('source', 'imported')->pluck('shift_occurrence_id')->map(fn ($id): int => (int) $id)->all();
                DB::table('roster_assignment_history')->where('monthly_roster_id', $roster->id)->where('source', 'imported')->delete();
                $roster->assignments()->where('source', 'imported')->delete();
                DB::table('roster_inputs')->whereBetween('roster_date', [$month.'-01', $month.'-31'])
                    ->whereIn('employee_id', array_map(fn (Employee $employee): int => (int) $employee->id, array_values($employees)))
                    ->delete();
            } elseif ($roster !== null && $roster->source_provenance !== null
                && ($roster->source_provenance['source_fingerprint'] ?? null) !== $source['source_fingerprint']) {
                throw new RuntimeException('The imported December source differs from ROSTER.md; rerun with --replace-imported-source after reviewing the local backup.');
            }
            if ($roster?->status === 'published') {
                return $this->summary($source, 0, 0, $roster->findings ?? []);
            }

            if ($roster === null) {
                $roster = MonthlyRoster::query()->create([
                    'roster_month' => $month.'-01',
                    'status' => 'draft',
                    'version' => 1,
                    'is_stale' => false,
                    'vacancies' => [],
                    'findings' => [],
                ]);
            }

            $occurrences = $this->ensureOccurrences($source);
            $sourceRows = $this->expandAssignments($source, $employees, $occurrences);
            $expectedOccurrenceIds = array_values(array_unique(array_map(fn (array $row): int => (int) $row['occurrence']->id, $sourceRows)));
            foreach (array_diff($obsoleteImportedOccurrenceIds, $expectedOccurrenceIds) as $obsoleteOccurrenceId) {
                $this->deleteUnreferencedObsoleteOccurrence((int) $obsoleteOccurrenceId, $month);
            }
            $importedAssignments = $this->persistAssignments($roster, $sourceRows);
            $planningInputs = $this->persistPlanningInputs($month, $source, $employees);
            if ($importedAssignments > 0) {
                $this->cutoff->invalidateFollowingDraft($month);
            }

            $assignmentLocks = $roster->assignments()->whereNotNull('employee_id')->get()
                ->map(fn (RosterAssignment $assignment): array => [
                    'place_id' => $assignment->place_key,
                    'employee_id' => (int) $assignment->employee_id,
                ])->values()->all();
            $unavailable = ['state' => 'unavailable', 'assignments' => []];
            $snapshot = $this->snapshots->build($month, $assignmentLocks, ['before' => $unavailable, 'after' => $unavailable], $assignmentLocks, false);
            $validation = $this->validator->validate($snapshot);
            $findings = $this->serializeFindings($validation);
            $vacancies = array_map(fn ($finding): array => [
                'place_id' => $finding->placeId,
                'finding_code' => $finding->code,
                'explanation' => 'Locul de personal nu este acoperit.',
            ], $validation->shortages);

            $sourceProvenance = $roster->source_provenance;
            if ($sourceProvenance === null || $replaceImportedSource) {
                $sourceProvenance = [
                    'source' => 'ROSTER.md',
                    'imported_at' => now()->toIso8601String(),
                    'source_fingerprint' => $source['source_fingerprint'],
                    'mapping_fingerprint' => $this->mappingFingerprint($mapping),
                    'source_assignment_count' => count($sourceRows),
                    'source_planning_input_count' => $this->sourcePlanningInputCount($source),
                ];
            }
            $roster->fill([
                'status' => 'draft',
                'source_provenance' => $sourceProvenance,
                'vacancies' => $vacancies,
                'findings' => $findings,
                'version' => $roster->version + (($importedAssignments + $planningInputs) > 0 && $roster->source_provenance !== null ? 1 : 0),
            ])->save();

            return $this->summary($source, $importedAssignments, $planningInputs, $findings);
        }, 3);
    }

    /** @return array{month: string, source: string, employees: array<string, array<int, string|null>>} */
    private function sourceData(): array
    {
        $source = json_decode(File::get(database_path('seeders/data/december_2026_roster.json')), true, flags: JSON_THROW_ON_ERROR);
        if (($source['month'] ?? null) !== '2026-12' || ($source['source'] ?? null) !== 'ROSTER.md' || ! is_array($source['employees'] ?? null)) {
            throw new RuntimeException('The December source roster data is invalid.');
        }
        $sourcePath = base_path('../ROSTER.md');
        if (File::isFile($sourcePath) && ($source['source_fingerprint'] ?? null) !== hash('sha256', File::get($sourcePath))) {
            throw new RuntimeException('The December source mirror is stale; update it from the latest ROSTER.md before importing.');
        }
        if (! preg_match('/^[a-f0-9]{64}$/', (string) ($source['source_fingerprint'] ?? ''))) {
            throw new RuntimeException('The December source fingerprint is missing or invalid.');
        }

        return $source;
    }

    /** @param array<string, array<int, string|null>> $source
     * @param  array<string, Employee>  $employees
     */
    private function assertReplaceableImportedSource(MonthlyRoster $roster, string $month, array $source, array $employees): void
    {
        if ($roster->status !== 'draft'
            || $roster->source_provenance === null
            || ($roster->source_provenance['source'] ?? null) !== 'ROSTER.md'
            || $roster->assignments()->where('source', '<>', 'imported')->exists()
            || DB::table('roster_assignment_history')->where('monthly_roster_id', $roster->id)->where('source', '<>', 'imported')->exists()) {
            throw new RuntimeException('December contains non-imported or locked data; refusing to replace the source roster.');
        }

        $expectedMarks = [];
        foreach ($source['employees'] as $label => $marks) {
            foreach ($marks as $index => $mark) {
                if (in_array($mark, ['C', 'L', 'E'], true)) {
                    $expectedMarks[] = [(int) $employees[$label]->id, $month.'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT), $mark];
                }
            }
        }
        $actualMarks = DB::table('roster_inputs')->whereBetween('roster_date', [$month.'-01', $month.'-31'])
            ->whereIn('employee_id', array_map(fn (Employee $employee): int => (int) $employee->id, array_values($employees)))
            ->orderBy('employee_id')->orderBy('roster_date')->get(['employee_id', 'roster_date', 'mark'])
            ->map(fn ($row): array => [(int) $row->employee_id, substr((string) $row->roster_date, 0, 10), (string) $row->mark])->all();
        usort($expectedMarks, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        if ($actualMarks !== $expectedMarks) {
            throw new RuntimeException('December planning marks differ from the source; refusing to replace the imported roster.');
        }
    }

    private function deleteUnreferencedObsoleteOccurrence(int $occurrenceId, string $month): void
    {
        $occurrence = ShiftOccurrence::query()->with('definition')->find($occurrenceId);
        if ($occurrence === null || $occurrence->status !== 'draft' || ! str_starts_with($occurrence->roster_date->toDateString(), $month.'-')) {
            return;
        }
        if (RosterAssignment::query()->where('shift_occurrence_id', $occurrenceId)->exists()
            || DB::table('roster_assignment_history')->where('shift_occurrence_id', $occurrenceId)->exists()) {
            return;
        }

        $occurrence->places()->delete();
        $occurrence->delete();
    }

    /** @param array<string, array<int, string|null>> $sourceEmployees
     * @return array<string, Employee>
     */
    private function validateMapping(array $mapping, array $sourceEmployees): array
    {
        if (array_diff(array_keys($sourceEmployees), array_keys($mapping)) !== []
            || array_diff(array_keys($mapping), array_keys($sourceEmployees)) !== []) {
            throw new InvalidArgumentException('Mapping must contain exactly one entry for every source roster label.');
        }

        $employeeIds = [];
        $employees = [];
        foreach ($sourceEmployees as $label => $_) {
            $entry = $mapping[$label] ?? null;
            if (! is_array($entry) || ! isset($entry['employee_id'], $entry['professional_role_code'])
                || ! is_int($entry['employee_id']) || ! is_string($entry['professional_role_code'])) {
                throw new InvalidArgumentException('Each mapping entry must include an employee_id and professional_role_code.');
            }
            if (isset($employeeIds[$entry['employee_id']])) {
                throw new InvalidArgumentException('Each source roster label must map to a distinct existing employee.');
            }
            $employeeIds[$entry['employee_id']] = true;
            $employee = Employee::query()->with(['professionalRole', 'qualifications'])->find($entry['employee_id']);
            if ($employee === null || $employee->professionalRole->code !== $entry['professional_role_code']) {
                throw new InvalidArgumentException('A mapping employee is missing or its professional role does not match the mapping.');
            }
            if (! in_array($entry['professional_role_code'], $this->allowedRoles($label), true)) {
                throw new InvalidArgumentException('A mapping professional role does not match its source roster label.');
            }
            $employees[$label] = $employee;
        }

        return $employees;
    }

    /** @return array<int, string> */
    private function allowedRoles(string $label): array
    {
        return match (true) {
            str_starts_with($label, 'Asistent ') => ['asistent-medical', 'asistenta-sefa'],
            str_starts_with($label, 'Infirmier ') => ['infirmier'],
            str_starts_with($label, 'Îngrijitor ') => ['ingrijitor'],
            $label === 'Registrator' => ['registrator'],
            $label === 'Brancardier' => ['brancardier'],
            default => [],
        };
    }

    /** @param array<string, mixed> $source
     * @return array<string, ShiftOccurrence>
     */
    private function ensureOccurrences(array $source): array
    {
        $keys = [];
        foreach ($source['employees'] as $codes) {
            foreach ($codes as $index => $code) {
                if (isset(self::SHIFTS[$code])) {
                    $keys['2026-12-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT).':'.self::SHIFTS[$code]] = true;
                }
            }
        }

        $occurrences = [];
        foreach (array_keys($keys) as $key) {
            [$date, $definitionCode] = explode(':', $key, 2);
            $definition = ShiftDefinition::query()->where('code', $definitionCode)->first();
            if ($definition === null) {
                throw new RuntimeException('A configured shift definition required by the source roster is missing.');
            }
            $version = $definition->versions()->whereDate('effective_from', '<=', $date)
                ->orderByDesc('effective_from')->orderByDesc('version_number')->first();
            if ($version === null) {
                throw new RuntimeException('A configured shift version required by the source roster is missing.');
            }
            $occurrence = ShiftOccurrence::query()->firstOrCreate(
                ['roster_date' => $date, 'shift_definition_id' => $definition->id],
                ['shift_definition_version_id' => $version->id, 'status' => 'draft'],
            );
            if ($occurrence->status !== 'draft') {
                throw new RuntimeException('The source roster cannot be imported into a published shift occurrence.');
            }
            if (! $occurrence->places()->exists()) {
                foreach ($version->requirements()->where('required_count', '>', 0)->get() as $requirement) {
                    for ($number = 1; $number <= (int) $requirement->required_count; $number++) {
                        $occurrence->places()->create([
                            'professional_role_id' => $requirement->professional_role_id,
                            'place_number' => $number,
                            'shift_staffing_requirement_id' => $requirement->id,
                        ]);
                    }
                }
            }
            $occurrences[$key] = $occurrence->load('version.requirements.professionalRole');
        }

        return $occurrences;
    }

    /** @param array<string, mixed> $source
     * @param  array<string, Employee>  $employees
     * @param  array<string, ShiftOccurrence>  $occurrences
     * @return array<int, array{occurrence: ShiftOccurrence, employee: Employee, place: ?ShiftOccurrencePlace, label: string, employee_role: string}>
     */
    private function expandAssignments(array $source, array $employees, array $occurrences): array
    {
        $rows = [];
        $rowsByOccurrence = [];
        foreach ($source['employees'] as $label => $codes) {
            $employee = $employees[$label];
            foreach ($codes as $index => $code) {
                if (! isset(self::SHIFTS[$code])) {
                    continue;
                }
                $date = '2026-12-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                $key = $date.':'.self::SHIFTS[$code];
                $rowsByOccurrence[$key][] = ['occurrence' => $occurrences[$key], 'employee' => $employee, 'label' => $label, 'employee_role' => $employee->professionalRole->code];
            }
        }

        $groups = [];
        foreach ($rowsByOccurrence as $sourceRows) {
            $occurrence = $sourceRows[0]['occurrence'];
            $substituteRoles = $this->substituteRolesForOccurrence($source, $employees, $occurrence, $sourceRows);
            foreach ($sourceRows as $row) {
                $requirementCode = $substituteRoles[(int) $row['employee']->id] ?? $row['employee_role'];
                if (in_array($requirementCode, ['infirmier', 'ingrijitor'], true)) {
                    $requirementCode = 'ingrijitor';
                }
                $groupKey = $occurrence->id.':'.$requirementCode;
                $groups[$groupKey][] = $row + ['requirement_code' => $requirementCode];
            }
        }

        foreach ($groups as $group) {
            $occurrence = $group[0]['occurrence'];
            $requirement = $occurrence->version->requirements->first(fn ($row): bool => $row->professionalRole->code === $group[0]['requirement_code']);
            if ($requirement === null) {
                throw new RuntimeException('A source roster assignment has no configured staffing requirement for its mapped employee role.');
            }
            $places = $occurrence->places()->where('shift_staffing_requirement_id', $requirement->id)->orderBy('place_number')->get();
            $nextNumber = ((int) $occurrence->places()->where('professional_role_id', $requirement->professional_role_id)->max('place_number')) + 1;
            while ($places->count() < count($group)) {
                $places->push($occurrence->places()->create([
                    'professional_role_id' => $requirement->professional_role_id,
                    'place_number' => $nextNumber++,
                    'shift_staffing_requirement_id' => $requirement->id,
                ]));
            }
            foreach ($group as $index => $row) {
                $rows[] = $row + ['place' => $places[$index]];
            }
        }

        return $rows;
    }

    /** @param array<string, Employee> $employees
     * @param  array<int, array{occurrence: ShiftOccurrence, employee: Employee, label: string, employee_role: string}>  $sourceRows
     * @return array<int, string> employee ID to designated staffing role code
     */
    private function substituteRolesForOccurrence(array $source, array $employees, ShiftOccurrence $occurrence, array $sourceRows): array
    {
        $dayIndex = (int) substr($occurrence->roster_date->toDateString(), -2) - 1;
        $substitutions = [];
        foreach ([
            'asistenta-sefa' => 'head_nurse_substitute',
            'registrator' => 'registrar_substitute',
        ] as $designatedRole => $qualificationCode) {
            $requirement = $occurrence->version->requirements->first(fn ($row): bool => $row->professionalRole->code === $designatedRole);
            if ($requirement === null || (int) $requirement->required_count < 1) {
                continue;
            }
            $designatedEmployeeId = $requirement->designated_employee_id;
            if ($designatedEmployeeId === null) {
                $designatedEmployees = array_filter($employees, fn (Employee $employee): bool => $employee->professionalRole->code === $designatedRole);
                if (count($designatedEmployees) !== 1) {
                    continue;
                }
                $designatedEmployeeId = (int) array_values($designatedEmployees)[0]->id;
            }
            $designatedLabel = array_search((int) $designatedEmployeeId, array_map(fn (Employee $employee): int => (int) $employee->id, $employees), true);
            $designatedMark = $designatedLabel === false ? null : ($source['employees'][$designatedLabel][$dayIndex] ?? null);
            $scheduledShiftCode = self::SHIFTS[$designatedMark] ?? null;
            $isUnavailable = in_array($designatedMark, ['C', 'L', 'E'], true)
                || ($scheduledShiftCode !== null && $scheduledShiftCode !== $occurrence->definition->code);
            if (! $isUnavailable) {
                continue;
            }

            $candidates = array_values(array_filter($sourceRows, fn (array $row): bool => $row['employee_role'] === 'asistent-medical'
                && $row['employee']->qualifications->contains('code', $qualificationCode)));
            if (count($candidates) > 1) {
                throw new RuntimeException('The source shift has multiple qualified substitutes for one unavailable designated role; refusing to guess the place mapping.');
            }
            if ($candidates === []) {
                continue;
            }
            $employeeId = (int) $candidates[0]['employee']->id;
            if (isset($substitutions[$employeeId])) {
                throw new RuntimeException('One source assignment qualifies for multiple unavailable designated roles; refusing to guess the place mapping.');
            }
            $substitutions[$employeeId] = $designatedRole;
        }

        return $substitutions;
    }

    /** @param array<int, array{occurrence: ShiftOccurrence, employee: Employee, place: ShiftOccurrencePlace, label: string, employee_role: string, requirement_code: string}> $rows */
    private function persistAssignments(MonthlyRoster $roster, array $rows): int
    {
        $inserted = 0;
        foreach ($rows as $row) {
            $place = $row['place'];
            $existing = RosterAssignment::query()->where('monthly_roster_id', $roster->id)->where('place_key', (string) $place->id)->first();
            if ($existing !== null) {
                if ($existing->source === 'imported' && (int) $existing->employee_id !== (int) $row['employee']->id) {
                    throw new RuntimeException('An imported source assignment conflicts with the existing imported assignment.');
                }

                continue;
            }
            $assignment = RosterAssignment::query()->create([
                'monthly_roster_id' => $roster->id,
                'shift_occurrence_id' => $row['occurrence']->id,
                'place_key' => (string) $place->id,
                'employee_id' => $row['employee']->id,
                'source' => 'imported',
                'source_label' => $row['label'],
            ]);
            DB::table('roster_assignment_history')->insert([
                'monthly_roster_id' => $roster->id,
                'shift_occurrence_id' => $row['occurrence']->id,
                'place_key' => $assignment->place_key,
                'previous_employee_id' => null,
                'current_employee_id' => $row['employee']->id,
                'changed_by_user_id' => null,
                'source' => 'imported',
                'source_label' => $row['label'],
                'reason' => 'Import inițial din ROSTER.md',
                'created_at' => now(),
            ]);
            $inserted++;
        }

        return $inserted;
    }

    /** @param array<string, mixed> $source
     * @param  array<string, Employee>  $employees
     */
    private function persistPlanningInputs(string $month, array $source, array $employees): int
    {
        $created = 0;
        foreach ($source['employees'] as $label => $marks) {
            foreach ($marks as $index => $mark) {
                if (! in_array($mark, ['C', 'L', 'E'], true)) {
                    continue;
                }
                $date = $month.'-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
                $input = DB::table('roster_inputs')->where('employee_id', $employees[$label]->id)->whereDate('roster_date', $date)->first();
                if ($input === null) {
                    DB::table('roster_inputs')->insert([
                        'employee_id' => $employees[$label]->id,
                        'roster_date' => $date,
                        'mark' => $mark,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $created++;
                }
            }
        }

        return $created;
    }

    private function sourcePlanningInputCount(array $source): int
    {
        return collect($source['employees'])->flatten()->filter(fn ($mark): bool => in_array($mark, ['C', 'L', 'E'], true))->count();
    }

    private function mappingFingerprint(array $mapping): string
    {
        ksort($mapping);

        return hash('sha256', json_encode($mapping, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function serializeFindings(RosterValidationResult $validation): array
    {
        $serialize = fn (array $findings): array => array_map(fn ($finding): array => [
            'code' => $finding->code,
            'occurrence_id' => $finding->occurrenceId,
            'employee_id' => $finding->employeeId,
            'place_id' => $finding->placeId,
            'details' => $finding->details,
        ], $findings);

        return [
            'hard_violations' => $serialize($validation->hardViolations),
            'warnings' => $serialize($validation->warnings),
            'shortages' => $serialize($validation->shortages),
            'preferences' => $serialize($validation->preferences),
            'context_findings' => $serialize($validation->contextFindings),
        ];
    }

    private function summary(array $source, int $importedAssignments, int $planningInputs, array $findings): array
    {
        $findingCount = collect($findings)->sum(fn ($items): int => is_array($items) ? count($items) : 0);

        return [
            'source_assignments' => collect($source['employees'])->flatten()->filter(fn ($code): bool => isset(self::SHIFTS[$code]))->count(),
            'imported_assignments' => $importedAssignments,
            'planning_inputs' => $planningInputs,
            'validation_findings' => $findingCount,
            'findings' => $findings,
        ];
    }
}
