<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\RosterInput;
use App\Models\ShiftOccurrence;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

final class RosterSnapshotBuilder
{
    public function __construct(
        private readonly AutomaticShiftOccurrenceCreator $occurrences,
        private readonly CalendarClassificationProvider $calendar,
    ) {}

    /** @param array<int, array{place_id: int|string, employee_id: int|string}> $preservedAssignments
     * @param  array<string, mixed>  $boundaryContext
     * @param  array<int, array{place_id: int|string, employee_id: int|string}>|null  $seedAssignments
     * @return array<string, mixed>
     */
    public function build(string $month, array $preservedAssignments = [], array $boundaryContext = [], ?array $seedAssignments = null, bool $createMissingOccurrences = true): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException('Month must use YYYY-MM format.');
        }
        if ($createMissingOccurrences) {
            $this->occurrences->createMissingForMonth($month);
        }
        $start = Carbon::createFromFormat('!Y-m-d', $month.'-01', 'Europe/Bucharest');
        $end = $start->copy()->endOfMonth();
        $employees = Employee::query()->with(['professionalRole', 'qualifications'])->orderBy('id')->get();
        $marks = RosterInput::query()->whereBetween('roster_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('employee_id')->orderBy('roster_date')->get()->groupBy('employee_id');
        $employeesById = $employees->keyBy(fn (Employee $employee): string => (string) $employee->id);
        $locksByPlace = collect($seedAssignments ?? $preservedAssignments)->keyBy(fn (array $assignment): string => (string) $assignment['place_id']);
        $occurrences = ShiftOccurrence::query()
            ->with(['definition', 'version.requirements.professionalRole', 'version.requirements.qualifications', 'places.requirement.professionalRole', 'places.requirement.qualifications'])
            ->whereBetween('roster_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('roster_date')->orderBy('id')->get();

        $calendarMonths = [$month => true];
        foreach ($occurrences as $occurrence) {
            if ($occurrence->version->ends_next_day) {
                $endDate = Carbon::parse($occurrence->roster_date->toDateString(), 'Europe/Bucharest')->addDay()->toDateString();
                $calendarMonths[substr($endDate, 0, 7)] = true;
            }
        }
        $calendar = [];
        foreach (array_keys($calendarMonths) as $calendarMonth) {
            $calendarStart = Carbon::createFromFormat('!Y-m-d', $calendarMonth.'-01', 'Europe/Bucharest');
            $calendarEnd = $calendarStart->copy()->endOfMonth();
            for ($date = $calendarStart; $date->lte($calendarEnd); $date->addDay()) {
                $dateString = $date->toDateString();
                $classification = $this->calendar->forDate($dateString);
                $metadata = $classification['metadata'];
                $calendar[] = [
                    'local_date' => $dateString,
                    'is_weekend' => $date->isWeekend(),
                    'is_legal_holiday' => (bool) ($metadata['is_public_holiday'] ?? false),
                    'is_closure' => (bool) ($metadata['closure']['is_closed'] ?? false),
                ];
            }
        }

        $employeeRows = $employees->map(fn (Employee $employee): array => [
            'employee_id' => (int) $employee->id,
            'professional_role_code' => $employee->professionalRole->code,
            'qualification_codes' => $employee->qualifications->pluck('code')->sort()->values()->all(),
            'planning_marks' => $marks->get($employee->id, collect())->map(fn (RosterInput $input): array => [
                'date' => $input->roster_date->toDateString(), 'mark' => $input->mark,
            ])->values()->all(),
        ])->all();

        $occurrenceRows = [];
        foreach ($occurrences as $occurrence) {
            $version = $occurrence->version;
            $rosterDate = $occurrence->roster_date->toDateString();
            $startLocal = Carbon::createFromFormat('!Y-m-d H:i:s', $rosterDate.' '.substr((string) $version->starts_local, 0, 8), 'Europe/Bucharest');
            $endDate = $version->ends_next_day ? $startLocal->copy()->addDay()->toDateString() : $rosterDate;
            $endLocal = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate.' '.substr((string) $version->ends_local, 0, 8), 'Europe/Bucharest');
            $requirements = [];
            $careRequirement = $version->requirements->first(fn ($requirement): bool => $requirement->professionalRole->code === StaffingRole::CARE_ROLE)
                ?? $version->requirements->first(fn ($requirement): bool => $requirement->professionalRole->code === 'infirmier');
            $careRequirementId = $careRequirement?->id;
            foreach ($version->requirements->sortBy('id') as $requirement) {
                $roleCode = $requirement->professionalRole->code;
                $row = [
                    'requirement_id' => (int) $requirement->id,
                    'required_count' => (int) $requirement->required_count,
                    'eligible_role_codes' => StaffingRole::eligibleCodes($roleCode),
                    'required_qualification_codes' => $requirement->qualifications->pluck('code')->sort()->values()->all(),
                    'designated_employee_id' => $requirement->designated_employee_id === null ? null : (int) $requirement->designated_employee_id,
                    'substitute_qualification_code' => $this->substituteQualification($roleCode),
                ];
                $requirements[] = $row;
            }

            $places = [];
            foreach ($occurrence->places->sortBy('id') as $place) {
                $requirement = $place->requirement;
                $requirementId = (string) $requirement->id;
                $row = [
                    'place_id' => (int) $place->id,
                    'requirement_id' => (int) $requirement->id,
                    'eligible_role_codes' => StaffingRole::eligibleCodes($requirement->professionalRole->code),
                    'required_qualification_codes' => $requirement->qualifications->pluck('code')->sort()->values()->all(),
                    'designated_employee_id' => $requirement->designated_employee_id === null ? null : (int) $requirement->designated_employee_id,
                    'substitute_qualification_code' => $this->substituteQualification($requirement->professionalRole->code),
                    'assigned_employee_id' => $locksByPlace->has((string) $place->id) ? (int) $locksByPlace->get((string) $place->id)['employee_id'] : null,
                    'replaced_by_place_id' => null,
                    'fallback_kind' => null,
                    'fallback_source_requirement_id' => null,
                    'fallback_source_place_id' => null,
                ];
                $places[] = $row;
            }

            foreach ($places as &$place) {
                if (! in_array('brancardier', $place['eligible_role_codes'], true) || $place['assigned_employee_id'] === null) {
                    continue;
                }
                $assigned = $employeesById->get((string) $place['assigned_employee_id']);
                $hasConcediu = $assigned?->professionalRole->code === 'brancardier'
                    && $marks->get($assigned->id, collect())->contains(fn (RosterInput $input): bool => $input->roster_date->toDateString() === $rosterDate && $input->mark === 'C');
                if (! $hasConcediu) {
                    continue;
                }
                $fallbackRequirement = $careRequirementId === null ? null : collect($requirements)->first(fn (array $requirement): bool => (string) $requirement['requirement_id'] === (string) $careRequirementId);
                if ($fallbackRequirement === null) {
                    $fallbackRequirement = [
                        'requirement_id' => 'fallback-care-'.$occurrence->id,
                        'required_count' => 0,
                        'eligible_role_codes' => StaffingRole::CARE_ROLES,
                        'required_qualification_codes' => [],
                        'designated_employee_id' => null,
                        'substitute_qualification_code' => null,
                    ];
                    $requirements[] = $fallbackRequirement;
                }
                $fallbackId = 'fallback-'.$place['place_id'];
                $place['replaced_by_place_id'] = $fallbackId;
                $places[] = [
                    'place_id' => $fallbackId,
                    'requirement_id' => $fallbackRequirement['requirement_id'],
                    'eligible_role_codes' => StaffingRole::CARE_ROLES,
                    'required_qualification_codes' => [],
                    'designated_employee_id' => null,
                    'substitute_qualification_code' => null,
                    'assigned_employee_id' => null,
                    'replaced_by_place_id' => null,
                    'fallback_kind' => 'brancardier_concediu',
                    'fallback_source_requirement_id' => $place['requirement_id'],
                    'fallback_source_place_id' => $place['place_id'],
                ];
            }
            unset($place);

            $occurrenceRows[] = [
                'occurrence_id' => (int) $occurrence->id,
                'roster_date' => $rosterDate,
                'starts_at' => $startLocal->toIso8601String(),
                'ends_at' => $endLocal->toIso8601String(),
                'scheduled_start_local' => $startLocal->format('Y-m-d\TH:i:s'),
                'scheduled_end_local' => $endLocal->format('Y-m-d\TH:i:s'),
                'configured_duration_hours' => $version->day_class === 'weekday' ? 8 : 12,
                'day_class' => $version->day_class,
                'shift_period' => $version->shift_period,
                'is_night' => (bool) $version->is_night,
                'staffing_requirements' => $requirements,
                'staffing_places' => $places,
            ];
        }

        $boundaryContext += [
            'before' => ['state' => 'unavailable', 'assignments' => []],
            'after' => ['state' => 'unavailable', 'assignments' => []],
        ];

        $knownPlaces = [];
        foreach ($occurrenceRows as $occurrence) {
            foreach ($occurrence['staffing_places'] as $place) {
                $knownPlaces[(string) $place['place_id']] = empty($place['replaced_by_place_id']);
            }
        }
        $employeeIds = $employees->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $solverLocks = [];
        foreach ($preservedAssignments as $assignment) {
            $placeId = (string) $assignment['place_id'];
            if (! array_key_exists($placeId, $knownPlaces) || ! in_array((string) $assignment['employee_id'], $employeeIds, true)) {
                throw new InvalidArgumentException('A preserved roster assignment references an unknown place or employee.');
            }
            if ($knownPlaces[$placeId]) {
                $solverLocks[] = $assignment;
            }
        }

        return [
            'target_month' => $month,
            'timezone' => 'Europe/Bucharest',
            'employees' => $employeeRows,
            'occurrences' => $occurrenceRows,
            'calendar' => $calendar,
            'boundary_context' => $boundaryContext,
            'preserved_assignments' => $solverLocks,
        ];
    }

    private function substituteQualification(string $roleCode): ?string
    {
        return match ($roleCode) {
            'asistenta-sefa' => 'head_nurse_substitute',
            'registrator' => 'registrar_substitute',
            default => null,
        };
    }
}
