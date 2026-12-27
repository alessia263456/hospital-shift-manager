<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\RosterInput;
use App\Models\ShiftOccurrence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
     * @param  array<int, int|string>  $persistedPlaceIds
     * @return array<string, mixed>
     */
    public function build(string $month, array $preservedAssignments = [], array $boundaryContext = [], ?array $seedAssignments = null, bool $createMissingOccurrences = true, ?array $planningInputs = null, array $persistedPlaceIds = []): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException('Month must use YYYY-MM format.');
        }
        if ($createMissingOccurrences) {
            $this->occurrences->createMissingForMonth($month);
        }
        $start = Carbon::createFromFormat('!Y-m-d', $month.'-01', 'Europe/Bucharest');
        $end = $start->copy()->endOfMonth();
        $allEmployees = Employee::query()->with(['professionalRole', 'qualifications'])->orderBy('id')->get();
        $employees = $allEmployees->whereNull('removed_at')->values();
        $marks = RosterInput::query()->whereBetween('roster_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('employee_id')->orderBy('roster_date')->get()->groupBy('employee_id');
        if ($planningInputs !== null) {
            $marks = collect($planningInputs)->map(fn (array $input): RosterInput => new RosterInput(['employee_id' => $input['employee_id'], 'roster_date' => $input['date'], 'mark' => $input['mark']]))->groupBy('employee_id');
        }
        $classifiedMarks = DB::table('classified_absence_days')->join('classified_absences', 'classified_absences.id', '=', 'classified_absence_days.classified_absence_id')
            ->where('classified_absences.status', 'active')->where('classified_absence_days.status', 'active')
            ->whereBetween('absence_date', [$start->toDateString(), $end->toDateString()])->get(['classified_absences.employee_id', 'absence_date', 'classification'])
            ->groupBy('employee_id');
        $employeesById = $allEmployees->keyBy(fn (Employee $employee): string => (string) $employee->id);
        $locksByPlace = collect($seedAssignments ?? $preservedAssignments)->keyBy(fn (array $assignment): string => (string) $assignment['place_id']);
        $persistedPlaces = collect($persistedPlaceIds)->mapWithKeys(fn (int|string $placeId): array => [(string) $placeId => true]);
        $occurrences = ShiftOccurrence::query()
            ->with(['definition', 'version.requirements.professionalRole', 'version.requirements.qualifications', 'places.requirement.professionalRole', 'places.requirement.qualifications'])
            ->whereBetween('roster_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('roster_date')->orderBy('id')->get();
        $shiftAssignmentsByEmployeeDate = [];
        foreach ($occurrences as $scheduledOccurrence) {
            foreach ($scheduledOccurrence->places as $scheduledPlace) {
                $assignment = $locksByPlace->get((string) $scheduledPlace->id);
                if ($assignment === null || ($assignment['employee_id'] ?? null) === null) {
                    continue;
                }
                $shiftAssignmentsByEmployeeDate[(string) $assignment['employee_id']][$scheduledOccurrence->roster_date->toDateString()][] = [
                    'occurrence_id' => (string) $scheduledOccurrence->id,
                    'shift_code' => $scheduledOccurrence->definition->code,
                ];
            }
        }
        $normalizedPlaceByPersistedPlace = [];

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
            'shift_premium_eligible' => (bool) $employee->shift_premium_eligible,
            'professional_role_code' => $employee->professionalRole->code,
            'qualification_codes' => $employee->qualifications->pluck('code')->sort()->values()->all(),
            'planning_marks' => $marks->get($employee->id, collect())->map(fn (RosterInput $input): array => [
                'date' => $input->roster_date->toDateString(), 'mark' => $input->mark,
            ])->concat($classifiedMarks->get($employee->id, collect())->map(fn (object $absence): array => [
                'date' => Carbon::parse($absence->absence_date)->toDateString(),
                'mark' => match ($absence->classification) {
                    'CO' => 'C',
                    'CM' => 'L',
                    default => 'E',
                },
                'classified_absence' => $absence->classification,
            ]))->values()->all(),
        ])->all();
        $employeesByProfessionalRole = $employees->map(fn (Employee $employee): array => [
            'employee_id' => (int) $employee->id,
            'professional_role_code' => $employee->professionalRole->code,
        ])->all();

        $occurrenceRows = [];
        foreach ($occurrences as $occurrence) {
            $version = $occurrence->version;
            $shiftCode = $occurrence->definition->code;
            $shiftName = $occurrence->definition->name;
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
                $substituteQualificationCode = StaffingRole::substituteQualification($roleCode);
                $row = [
                    'requirement_id' => (int) $requirement->id,
                    'role_code' => $roleCode,
                    'role_name' => StaffingRole::label($roleCode, $requirement->professionalRole->name),
                    'required_count' => (int) $requirement->required_count,
                    'eligible_role_codes' => StaffingRole::eligibleCodes($roleCode, $shiftCode),
                    'required_qualification_codes' => $requirement->qualifications->pluck('code')->sort()->values()->all(),
                    'designated_role_code' => $substituteQualificationCode === null ? null : $roleCode,
                    'designated_employee_id' => $requirement->designated_employee_id === null
                        ? ($substituteQualificationCode === null ? null : StaffingRole::designatedEmployeeId($roleCode, $employeesByProfessionalRole))
                        : (int) $requirement->designated_employee_id,
                    'substitute_role_code' => StaffingRole::substituteRoleCode($roleCode),
                    'substitute_qualification_code' => $substituteQualificationCode,
                ];
                $requirements[] = $row;
            }

            $places = [];
            $placesByRequirement = $occurrence->places
                ->sortBy(fn ($place): string => sprintf('%010d:%010d', (int) $place->place_number, (int) $place->id))
                ->groupBy(fn ($place): string => (string) $place->shift_staffing_requirement_id);
            foreach ($version->requirements->sortBy('id') as $requirement) {
                $requirementPlaces = $placesByRequirement->get((string) $requirement->id, collect());
                $retainedPlaces = $requirementPlaces->filter(fn ($place): bool => $locksByPlace->has((string) $place->id) || $persistedPlaces->has((string) $place->id));
                $retainedOverageIds = $retainedPlaces->slice((int) $requirement->required_count)->mapWithKeys(fn ($place): array => [(string) $place->id => true]);
                $unassignedPlaces = $requirementPlaces->reject(fn ($place): bool => $retainedPlaces->contains('id', $place->id));
                $activePlaces = $retainedPlaces->concat($unassignedPlaces->take(max(0, (int) $requirement->required_count - $retainedPlaces->count())))
                    ->sortBy(fn ($place): string => sprintf('%010d:%010d', (int) $place->place_number, (int) $place->id));

                foreach ($activePlaces as $place) {
                    $requirement = $place->requirement;
                    $roleCode = $requirement->professionalRole->code;
                    $substituteQualificationCode = StaffingRole::substituteQualification($roleCode);
                    $row = [
                        'place_id' => (int) $place->id,
                        'requirement_id' => (int) $requirement->id,
                        'role_code' => $roleCode,
                        'role_name' => StaffingRole::label($roleCode, $requirement->professionalRole->name),
                        'required_count' => (int) $requirement->required_count,
                        'eligible_role_codes' => StaffingRole::eligibleCodes($roleCode, $shiftCode),
                        'required_qualification_codes' => $requirement->qualifications->pluck('code')->sort()->values()->all(),
                        'designated_role_code' => $substituteQualificationCode === null ? null : $roleCode,
                        'designated_employee_id' => $requirement->designated_employee_id === null
                            ? ($substituteQualificationCode === null ? null : StaffingRole::designatedEmployeeId($roleCode, $employeesByProfessionalRole))
                            : (int) $requirement->designated_employee_id,
                        'substitute_role_code' => StaffingRole::substituteRoleCode($roleCode),
                        'substitute_qualification_code' => $substituteQualificationCode,
                        'manual_overage' => $retainedOverageIds->has((string) $place->id),
                        'assigned_employee_id' => $locksByPlace->get((string) $place->id)['employee_id'] ?? null,
                        'replaced_by_place_id' => null,
                        'fallback_kind' => null,
                        'fallback_source_requirement_id' => null,
                        'fallback_source_place_id' => null,
                    ];
                    $places[] = $row;
                }
            }

            // Older imported rosters stored a qualified substitute against a
            // regular assistant place. Interpret that existing assignment as
            // the designated place when its role holder is unavailable, while
            // leaving the saved employee/date/shift assignment untouched.
            foreach ($places as $designatedIndex => $designatedPlace) {
                $substituteRoleCode = $designatedPlace['substitute_role_code'] ?? null;
                $substituteQualificationCode = $designatedPlace['substitute_qualification_code'] ?? null;
                $designatedEmployeeId = $designatedPlace['designated_employee_id'] ?? null;
                if ($substituteRoleCode === null || $substituteQualificationCode === null || $designatedEmployeeId === null
                    || $designatedPlace['assigned_employee_id'] !== null) {
                    continue;
                }

                $designatedEmployee = $employeesById->get((string) $designatedEmployeeId);
                $isUnavailable = $designatedEmployee !== null && $marks->get($designatedEmployee->id, collect())
                    ->contains(fn (RosterInput $input): bool => $input->roster_date->toDateString() === $rosterDate && in_array($input->mark, ['C', 'L', 'E'], true));
                if (! $isUnavailable) {
                    foreach ($shiftAssignmentsByEmployeeDate[(string) $designatedEmployeeId][$rosterDate] ?? [] as $scheduledShift) {
                        if ($scheduledShift['occurrence_id'] !== (string) $occurrence->id && $scheduledShift['shift_code'] !== $shiftCode) {
                            $isUnavailable = true;
                            break;
                        }
                    }
                }
                if (! $isUnavailable) {
                    continue;
                }

                $candidateIndexes = [];
                foreach ($places as $sourceIndex => $sourcePlace) {
                    if ($sourceIndex === $designatedIndex || $sourcePlace['assigned_employee_id'] === null
                        || $sourcePlace['role_code'] !== 'asistent-medical') {
                        continue;
                    }
                    $candidate = $employeesById->get((string) $sourcePlace['assigned_employee_id']);
                    if ($candidate !== null && $candidate->professionalRole->code === $substituteRoleCode
                        && $candidate->qualifications->contains('code', $substituteQualificationCode)
                        && in_array($substituteRoleCode, $sourcePlace['eligible_role_codes'], true)) {
                        $candidateIndexes[] = $sourceIndex;
                    }
                }

                if (count($candidateIndexes) !== 1) {
                    continue;
                }

                $sourceIndex = $candidateIndexes[0];
                $places[$designatedIndex]['assigned_employee_id'] = $places[$sourceIndex]['assigned_employee_id'];
                $places[$sourceIndex]['assigned_employee_id'] = null;
                $normalizedPlaceByPersistedPlace[(string) $places[$sourceIndex]['place_id']] = (string) $designatedPlace['place_id'];
                $sourceRequirement = $places[$sourceIndex]['requirement_id'];
                $sourceCount = count(array_filter($places, fn (array $place): bool => $place['requirement_id'] === $sourceRequirement));
                if ($sourceCount > $places[$sourceIndex]['required_count']) {
                    unset($places[$sourceIndex]);
                }
            }

            // Existing rosters can store a Head Nurse on a zero-count dedicated
            // place for S2, S3, D12 or N12. Preserve the stored assignment but
            // recognize it against the regular assistant place in this snapshot.
            foreach ($places as $headNurseIndex => $headNursePlace) {
                if ($headNursePlace['role_code'] !== 'asistenta-sefa' || $headNursePlace['assigned_employee_id'] === null
                    || (int) $headNursePlace['required_count'] !== 0 || $shiftCode === 'weekday_morning') {
                    continue;
                }
                $headNurse = $employeesById->get((string) $headNursePlace['assigned_employee_id']);
                if ($headNurse?->professionalRole->code !== 'asistenta-sefa') {
                    continue;
                }
                foreach ($places as $assistantIndex => $assistantPlace) {
                    if ($assistantPlace['role_code'] !== 'asistent-medical' || $assistantPlace['assigned_employee_id'] !== null
                        || ! in_array('asistenta-sefa', $assistantPlace['eligible_role_codes'], true)) {
                        continue;
                    }
                    $places[$assistantIndex]['assigned_employee_id'] = $headNursePlace['assigned_employee_id'];
                    $normalizedPlaceByPersistedPlace[(string) $headNursePlace['place_id']] = (string) $assistantPlace['place_id'];
                    unset($places[$headNurseIndex]);
                    break;
                }
            }
            $places = array_values($places);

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
                'shift_code' => $shiftCode,
                'shift_name' => $shiftName,
                'roster_date' => $rosterDate,
                'starts_local_time' => substr((string) $version->starts_local, 0, 8),
                'ends_local_time' => substr((string) $version->ends_local, 0, 8),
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
        $employeeIds = $allEmployees->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $activeEmployeeIds = $employees->pluck('id')->map(fn ($id): string => (string) $id)->all();
        $solverLocks = [];
        foreach ($preservedAssignments as $assignment) {
            $placeId = $normalizedPlaceByPersistedPlace[(string) $assignment['place_id']] ?? (string) $assignment['place_id'];
            if (! array_key_exists($placeId, $knownPlaces) || ! in_array((string) $assignment['employee_id'], $employeeIds, true)) {
                throw new InvalidArgumentException('A preserved roster assignment references an unknown place or employee.');
            }
            if ($knownPlaces[$placeId] && in_array((string) $assignment['employee_id'], $activeEmployeeIds, true)) {
                $solverLocks[] = array_replace($assignment, ['place_id' => $placeId]);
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
}
