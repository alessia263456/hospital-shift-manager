<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class WholeRosterValidator
{
    private const TIMEZONE = 'Europe/Bucharest';

    private const CARE_ROLES = ['infirmier', 'ingrijitor'];

    private const HARD_MARKS = ['C', 'L', 'E'];

    private const PREFERENCE_MARKS = ['PD', 'PA', 'PN'];

    public function __construct(private readonly ScheduledHourAllocator $hourAllocator = new ScheduledHourAllocator) {}

    /** @param array<string, mixed> $snapshot */
    public function validate(array $snapshot): RosterValidationResult
    {
        $hard = [];
        $warnings = [];
        $shortages = [];
        $preferences = [];
        $contextFindings = [];
        $employees = [];
        foreach ($snapshot['employees'] ?? [] as $employee) {
            $employees[(string) $employee['employee_id']] = $employee;
        }

        $calendar = [];
        foreach ($snapshot['calendar'] ?? [] as $day) {
            $calendar[$day['local_date']] = $day;
        }

        $assignments = [];
        $shiftAssignmentsByEmployeeDate = [];
        foreach ($snapshot['occurrences'] ?? [] as $scheduledOccurrence) {
            foreach ($scheduledOccurrence['staffing_places'] ?? [] as $scheduledPlace) {
                $scheduledEmployeeId = $scheduledPlace['assigned_employee_id'] ?? null;
                if ($scheduledEmployeeId === null || ! empty($scheduledPlace['replaced_by_place_id'])) {
                    continue;
                }
                $shiftAssignmentsByEmployeeDate[(string) $scheduledEmployeeId][(string) $scheduledOccurrence['roster_date']][] = [
                    'occurrence_id' => (string) ($scheduledOccurrence['occurrence_id'] ?? ''),
                    'shift_code' => (string) ($scheduledOccurrence['shift_code'] ?? ''),
                ];
            }
        }
        $allPlaceIds = [];
        foreach ($snapshot['occurrences'] ?? [] as $occurrence) {
            $this->checkShiftPattern($occurrence, $hard);
            $requirements = [];
            foreach ($occurrence['staffing_requirements'] ?? [] as $requirement) {
                $requirements[(string) $requirement['requirement_id']] = $requirement;
            }
            $places = $occurrence['staffing_places'] ?? [];
            $placesById = [];
            foreach ($places as $place) {
                $id = (string) ($place['place_id'] ?? '');
                if ($id === '' || isset($placesById[$id]) || isset($allPlaceIds[$id])) {
                    $hard[] = $this->finding(RosterRuleCode::PLACE_ID_DUPLICATE, $occurrence, $place, ['place_id' => $id]);
                }
                $placesById[$id] = $place;
                $allPlaceIds[$id] = true;
            }

            $fallbackTriggers = $this->validateFallbacks($occurrence, $requirements, $places, $placesById, $employees, $hard);
            $this->validateRequirementCounts($occurrence, $requirements, $places, $fallbackTriggers, $hard);
            foreach ($requirements as $requirementId => $requirement) {
                $configuredCount = count(array_filter($places, fn (array $place): bool => (string) ($place['requirement_id'] ?? '') === (string) $requirementId && empty($place['manual_overage']) && empty($place['replaced_by_place_id'])));
                $assignedCount = count(array_filter($places, fn (array $place): bool => (string) ($place['requirement_id'] ?? '') === (string) $requirementId && empty($place['replaced_by_place_id']) && ($place['assigned_employee_id'] ?? null) !== null));
                if ($assignedCount > $configuredCount) {
                    $warnings[] = $this->finding(RosterRuleCode::STAFFING_OVERAGE, $occurrence, null, ['requirement_id' => $requirementId, 'actual' => $assignedCount, 'required' => $configuredCount]);
                }
            }

            foreach ($places as $place) {
                if (! empty($place['replaced_by_place_id'])) {
                    continue;
                }
                $requirement = $requirements[(string) ($place['requirement_id'] ?? '')] ?? [];
                $assignedId = $place['assigned_employee_id'] ?? null;
                if ($assignedId === null) {
                    $shortages[] = $this->finding(RosterRuleCode::PLACE_UNFILLED, $occurrence, $place);

                    continue;
                }
                $employee = $employees[(string) $assignedId] ?? null;
                if ($employee === null || $employee['professional_role_code'] === 'medic-sef' || ! $this->roleMatches($place, $requirement, (string) $employee['professional_role_code'])) {
                    $hard[] = $this->finding(RosterRuleCode::ROLE_MISMATCH, $occurrence, $place, ['employee_role' => $employee['professional_role_code'] ?? null]);
                }
                $requiredQualifications = $place['required_qualification_codes'] ?? $requirement['required_qualification_codes'] ?? [];
                foreach ($requiredQualifications as $qualification) {
                    if (! in_array($qualification, $employee['qualification_codes'] ?? [], true)) {
                        $hard[] = $this->finding(RosterRuleCode::QUALIFICATION_MISSING, $occurrence, $place, ['qualification_code' => $qualification]);
                    }
                }
                $designatedRole = $place['designated_role_code'] ?? $requirement['designated_role_code'] ?? null;
                $designatedId = $place['designated_employee_id'] ?? $requirement['designated_employee_id'] ?? null;
                if ($designatedId === null && $designatedRole !== null) {
                    $designatedId = $this->employeeIdForRole($employees, (string) $designatedRole);
                }
                $substituteRole = $place['substitute_role_code'] ?? $requirement['substitute_role_code'] ?? null;
                $isSubstitute = $substituteRole !== null && ($employee['professional_role_code'] ?? null) === $substituteRole;
                if ($isSubstitute || ($designatedId !== null && (string) $assignedId !== (string) $designatedId)) {
                    $designated = $designatedId === null ? null : ($employees[(string) $designatedId] ?? null);
                    $trigger = $designated !== null && ($this->hasHardMark($designated, $occurrence['roster_date'])
                        || $this->hasOtherSameDateShiftAssignment($shiftAssignmentsByEmployeeDate[(string) $designatedId][(string) $occurrence['roster_date']] ?? [], $occurrence));
                    $substituteCode = $place['substitute_qualification_code'] ?? $requirement['substitute_qualification_code'] ?? null;
                    if (! $trigger) {
                        $hard[] = $this->finding(RosterRuleCode::DESIGNATED_EMPLOYEE_REQUIRED, $occurrence, $place, ['designated_employee_id' => $designatedId]);
                    } elseif ($substituteCode !== null && ! in_array($substituteCode, $employee['qualification_codes'] ?? [], true)) {
                        $hard[] = $this->finding(RosterRuleCode::QUALIFICATION_MISSING, $occurrence, $place, ['qualification_code' => $substituteCode]);
                    }
                }

                if ($employee !== null) {
                    $mark = $this->markFor($employee, $occurrence['roster_date']);
                    if (in_array($mark, self::HARD_MARKS, true)) {
                        $hard[] = $this->finding(RosterRuleCode::HARD_MARK, $occurrence, $place, ['mark' => $mark]);
                    } elseif (in_array($mark, self::PREFERENCE_MARKS, true)) {
                        $expectedPeriod = ['PD' => 'morning', 'PA' => 'afternoon', 'PN' => 'night'][$mark];
                        $code = $occurrence['shift_period'] === $expectedPeriod ? RosterRuleCode::PREFERENCE_MATCH : RosterRuleCode::PREFERENCE_MISMATCH;
                        $preferences[] = $this->finding($code, $occurrence, $place, ['mark' => $mark]);
                    }
                    $assignments[] = $this->assignment($occurrence, $place, $employee);
                }
            }
        }

        $boundaryComplete = true;
        foreach (['before', 'after'] as $side) {
            $boundary = $snapshot['boundary_context'][$side] ?? ['state' => 'unavailable', 'assignments' => []];
            if (($boundary['state'] ?? 'unavailable') !== 'complete') {
                $boundaryComplete = false;
                $contextFindings[] = new RosterFinding(RosterRuleCode::BOUNDARY_UNAVAILABLE, null, null, null, ['boundary' => $side]);
            }
            foreach ($boundary['assignments'] ?? [] as $assignment) {
                $employeeId = $assignment['employee_id'] ?? $assignment['assigned_employee_id'] ?? null;
                if ($employeeId !== null) {
                    $assignments[] = $this->boundaryAssignment($assignment, (int) $employeeId);
                }
            }
        }

        $this->validateAssignmentConflicts($assignments, $hard, $warnings);
        $this->validateNightLimits($assignments, $snapshot['target_month'] ?? '', $hard);
        $monthlyScheduledHours = $this->validateHourCaps($assignments, $calendar, $snapshot['target_month'] ?? '', $hard, $warnings);

        return new RosterValidationResult(
            $this->ordered($hard),
            $this->ordered($warnings),
            $this->ordered($shortages),
            $this->ordered($preferences),
            $boundaryComplete,
            $this->ordered($contextFindings),
            $monthlyScheduledHours,
        );
    }

    /** @param array<int, RosterFinding> $findings */
    private function checkShiftPattern(array $occurrence, array &$findings): void
    {
        $start = substr((string) ($occurrence['scheduled_start_local'] ?? ''), 11, 8);
        $end = substr((string) ($occurrence['scheduled_end_local'] ?? ''), 11, 8);
        $endDate = substr((string) ($occurrence['scheduled_end_local'] ?? ''), 0, 10);
        $startDate = (string) ($occurrence['roster_date'] ?? '');
        $isOvernight = $endDate !== $startDate;
        $class = (string) ($occurrence['day_class'] ?? '');
        $period = (string) ($occurrence['shift_period'] ?? '');
        $night = (bool) ($occurrence['is_night'] ?? false);
        $pattern = match ([$class, $period]) {
            ['weekday', 'morning'] => [$start === '07:00:00' && $end === '15:00:00' && ! $isOvernight && (int) $occurrence['configured_duration_hours'] === 8 && ! $night],
            ['weekday', 'afternoon'] => [$start === '15:00:00' && $end === '23:00:00' && ! $isOvernight && (int) $occurrence['configured_duration_hours'] === 8 && ! $night],
            ['weekday', 'night'] => [$start === '23:00:00' && $end === '07:00:00' && $isOvernight && (int) $occurrence['configured_duration_hours'] === 8 && $night],
            ['weekend_holiday', 'morning'] => [$start === '07:00:00' && $end === '19:00:00' && ! $isOvernight && (int) $occurrence['configured_duration_hours'] === 12 && ! $night],
            ['weekend_holiday', 'night'] => [$start === '19:00:00' && $end === '07:00:00' && $isOvernight && (int) $occurrence['configured_duration_hours'] === 12 && $night],
            default => [false],
        };
        if (! $pattern[0]) {
            $findings[] = $this->finding(RosterRuleCode::SHIFT_PATTERN_MISMATCH, $occurrence);
        }
    }

    /** @return array<string, int> map requirement ID to number of active triggers */
    private function validateFallbacks(array $occurrence, array $requirements, array $places, array $placesById, array $employees, array &$hard): array
    {
        $triggers = [];
        foreach ($places as $source) {
            $requirement = $requirements[(string) ($source['requirement_id'] ?? '')] ?? [];
            $roles = $source['eligible_role_codes'] ?? $requirement['eligible_role_codes'] ?? [];
            if (! in_array('brancardier', $roles, true)) {
                continue;
            }
            $assigned = $source['assigned_employee_id'] ?? null;
            $employee = $assigned === null ? null : ($employees[(string) $assigned] ?? null);
            $isTrigger = $assigned !== null
                && ($employee['professional_role_code'] ?? null) === 'brancardier'
                && $this->markFor($employee ?? [], $occurrence['roster_date']) === 'C';
            if ($isTrigger) {
                $triggers[(string) $source['place_id']] = (string) $source['requirement_id'];
            }
        }

        $fallbacksBySource = [];
        foreach ($places as $fallback) {
            $hasMetadata = ($fallback['fallback_kind'] ?? null) !== null || ($fallback['fallback_source_requirement_id'] ?? null) !== null || ($fallback['fallback_source_place_id'] ?? null) !== null;
            if (! $hasMetadata) {
                continue;
            }
            $sourceId = (string) ($fallback['fallback_source_place_id'] ?? '');
            $fallbacksBySource[$sourceId][] = $fallback;
            $source = $placesById[$sourceId] ?? null;
            $sourceRequirement = $source === null ? null : ($requirements[(string) $source['requirement_id']] ?? null);
            $targetRequirement = $requirements[(string) ($fallback['requirement_id'] ?? '')] ?? null;
            $targetRoles = $fallback['eligible_role_codes'] ?? $targetRequirement['eligible_role_codes'] ?? [];
            $requirementRoles = $targetRequirement['eligible_role_codes'] ?? [];
            $properSource = $source !== null
                && in_array('brancardier', $source['eligible_role_codes'] ?? $sourceRequirement['eligible_role_codes'] ?? [], true)
                && (string) ($fallback['fallback_source_requirement_id'] ?? '') === (string) ($source['requirement_id'] ?? '')
                && (string) ($fallback['fallback_source_requirement_id'] ?? '') === (string) ($sourceRequirement['requirement_id'] ?? '')
                && ($source['replaced_by_place_id'] ?? null) === ($fallback['place_id'] ?? null);
            $properTarget = in_array('infirmier', $targetRoles, true) && in_array('ingrijitor', $targetRoles, true)
                && in_array('infirmier', $requirementRoles, true) && in_array('ingrijitor', $requirementRoles, true)
                && $targetRequirement !== null;
            $triggered = isset($triggers[$sourceId]);
            if (($fallback['fallback_kind'] ?? null) !== 'brancardier_concediu' || ! $properSource || ! $properTarget) {
                $hard[] = $this->finding(RosterRuleCode::FALLBACK_INVALID, $occurrence, $fallback);
            } elseif (! $triggered) {
                $hard[] = $this->finding(RosterRuleCode::FALLBACK_UNEXPECTED, $occurrence, $fallback);
            }
        }

        foreach ($fallbacksBySource as $sourceId => $fallbacks) {
            if (count($fallbacks) > 1) {
                foreach ($fallbacks as $fallback) {
                    $hard[] = $this->finding(RosterRuleCode::FALLBACK_DUPLICATE, $occurrence, $fallback, ['source_place_id' => $sourceId]);
                }
            }
        }
        foreach ($places as $source) {
            $replacementId = $source['replaced_by_place_id'] ?? null;
            if ($replacementId === null) {
                continue;
            }
            $replacement = $placesById[(string) $replacementId] ?? null;
            $hasFallbackMetadata = $replacement !== null && ($replacement['fallback_kind'] ?? null) !== null;
            if (! $hasFallbackMetadata && ! isset($triggers[(string) $source['place_id']])) {
                $hard[] = $this->finding(RosterRuleCode::FALLBACK_INVALID, $occurrence, $source, ['replaced_by_place_id' => $replacementId]);
            }
        }
        foreach ($triggers as $sourceId => $sourceRequirementId) {
            $matching = $fallbacksBySource[$sourceId] ?? [];
            if ($matching === []) {
                $source = $placesById[$sourceId] ?? [];
                $hard[] = $this->finding(RosterRuleCode::FALLBACK_MISSING, $occurrence, $source, ['source_requirement_id' => $sourceRequirementId]);
            }
        }

        return $triggers;
    }

    private function validateRequirementCounts(array $occurrence, array $requirements, array $places, array $triggers, array &$hard): void
    {
        $counts = [];
        foreach ($places as $place) {
            if (! empty($place['manual_overage'])) {
                continue;
            }
            $id = (string) ($place['requirement_id'] ?? '');
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
        $fallbackByRequirement = [];
        foreach ($places as $place) {
            if (($place['fallback_kind'] ?? null) === 'brancardier_concediu') {
                $id = (string) ($place['requirement_id'] ?? '');
                $fallbackByRequirement[$id] = ($fallbackByRequirement[$id] ?? 0) + 1;
            }
        }
        foreach ($requirements as $id => $requirement) {
            $expected = (int) ($requirement['required_count'] ?? 0) + ($fallbackByRequirement[$id] ?? 0);
            if (($counts[$id] ?? 0) !== $expected) {
                $hard[] = $this->finding(RosterRuleCode::PLACE_COUNT_MISMATCH, $occurrence, null, ['requirement_id' => $id, 'expected' => $expected, 'actual' => $counts[$id] ?? 0]);
            }
        }
        foreach ($triggers as $sourceId => $sourceRequirementId) {
            $source = null;
            foreach ($places as $place) {
                if ((string) $place['place_id'] === $sourceId) {
                    $source = $place;
                    break;
                }
            }
            if ($source !== null && empty($source['replaced_by_place_id'])) {
                $hard[] = $this->finding(RosterRuleCode::FALLBACK_INVALID, $occurrence, $source, ['source_requirement_id' => $sourceRequirementId]);
            }
        }
    }

    private function roleMatches(array $place, array $requirement, string $role): bool
    {
        $eligible = $place['eligible_role_codes'] ?? $requirement['eligible_role_codes'] ?? [];

        return in_array($role, $eligible, true);
    }

    private function hasHardMark(array $employee, string $date): bool
    {
        return in_array($this->markFor($employee, $date), self::HARD_MARKS, true);
    }

    /** @param array<int, array{occurrence_id: string, shift_code: string}> $assignments */
    private function hasOtherSameDateShiftAssignment(array $assignments, array $occurrence): bool
    {
        foreach ($assignments as $assignment) {
            if ($assignment['occurrence_id'] !== (string) ($occurrence['occurrence_id'] ?? '')
                && $assignment['shift_code'] !== (string) ($occurrence['shift_code'] ?? '')) {
                return true;
            }
        }

        return false;
    }

    private function markFor(array $employee, string $date): ?string
    {
        foreach ($employee['planning_marks'] ?? [] as $mark) {
            if (($mark['date'] ?? null) === $date) {
                return (string) $mark['mark'];
            }
        }

        return null;
    }

    /** @param array<string, array<string, mixed>> $employees */
    private function employeeIdForRole(array $employees, string $roleCode): ?int
    {
        $matches = array_values(array_filter($employees, fn (array $employee): bool => ($employee['professional_role_code'] ?? null) === $roleCode));

        return count($matches) === 1 ? (int) $matches[0]['employee_id'] : null;
    }

    private function assignment(array $occurrence, array $place, array $employee): array
    {
        return [
            'employee_id' => (int) $employee['employee_id'], 'occurrence_id' => $occurrence['occurrence_id'],
            'roster_date' => $occurrence['roster_date'], 'starts_at' => $occurrence['starts_at'], 'ends_at' => $occurrence['ends_at'],
            'configured_duration_hours' => (int) $occurrence['configured_duration_hours'], 'is_night' => (bool) $occurrence['is_night'],
            'scheduled_start_local' => $occurrence['scheduled_start_local'], 'scheduled_end_local' => $occurrence['scheduled_end_local'],
            'place_id' => $place['place_id'], 'boundary' => false, 'is_target' => true,
        ];
    }

    private function boundaryAssignment(array $assignment, int $employeeId): array
    {
        return $assignment + ['employee_id' => $employeeId, 'occurrence_id' => $assignment['occurrence_id'] ?? null,
            'configured_duration_hours' => (int) ($assignment['configured_duration_hours'] ?? 8), 'is_night' => (bool) ($assignment['is_night'] ?? false),
            'place_id' => $assignment['place_id'] ?? null, 'boundary' => true, 'is_target' => false];
    }

    private function validateAssignmentConflicts(array $assignments, array &$hard, array &$warnings): void
    {
        $byEmployee = [];
        foreach ($assignments as $assignment) {
            $byEmployee[(string) $assignment['employee_id']][] = $assignment;
        }
        foreach ($byEmployee as $employeeId => $employeeAssignments) {
            usort($employeeAssignments, fn (array $a, array $b): int => (new DateTimeImmutable($a['starts_at']))->getTimestamp() <=> (new DateTimeImmutable($b['starts_at']))->getTimestamp());
            $byDate = [];
            foreach ($employeeAssignments as $assignment) {
                $byDate[(string) $assignment['roster_date']][] = $assignment;
            }
            foreach ($byDate as $sameDateAssignments) {
                if (count($sameDateAssignments) < 2) {
                    continue;
                }
                foreach ($sameDateAssignments as $assignment) {
                    if ($assignment['is_target'] ?? false) {
                        $hard[] = new RosterFinding(RosterRuleCode::SAME_ROSTER_DATE, $assignment['occurrence_id'], (int) $employeeId, $assignment['place_id']);
                    }
                }
                for ($index = 0; $index < count($sameDateAssignments); $index++) {
                    for ($next = $index + 1; $next < count($sameDateAssignments); $next++) {
                        $first = $sameDateAssignments[$index];
                        $second = $sameDateAssignments[$next];
                        $firstEnd = new DateTimeImmutable($first['ends_at']);
                        $secondStart = new DateTimeImmutable($second['starts_at']);
                        if ($secondStart < $firstEnd) {
                            $targetAssignment = ($second['is_target'] ?? false) ? $second : (($first['is_target'] ?? false) ? $first : null);
                            if ($targetAssignment !== null) {
                                $hard[] = new RosterFinding(RosterRuleCode::OVERLAP, $targetAssignment['occurrence_id'], (int) $employeeId, $targetAssignment['place_id']);
                            }
                        }
                    }
                }
            }

            $previous = null;
            $workStreakLength = 0;
            $fifthDayEnd = null;
            $postFifthRestEvaluated = false;
            $lastWorkDate = null;
            foreach ($byDate as $date => $dateAssignments) {
                usort($dateAssignments, fn (array $a, array $b): int => strcmp($a['starts_at'], $b['starts_at']));
                $firstForDate = $dateAssignments[0];
                $lastForDate = $dateAssignments[array_key_last($dateAssignments)];

                // Every historical shift remains in the sequence. Findings are
                // emitted only when a target-month assignment participates.
                if ($previous !== null) {
                    $previousEnd = new DateTimeImmutable($previous['ends_at']);
                    $currentStart = new DateTimeImmutable($firstForDate['starts_at']);
                    $targetAssignment = ($firstForDate['is_target'] ?? false) ? $firstForDate : (($previous['is_target'] ?? false) ? $previous : null);
                    if ($targetAssignment !== null) {
                        if ($currentStart < $previousEnd) {
                            $hard[] = new RosterFinding(RosterRuleCode::OVERLAP, $targetAssignment['occurrence_id'], (int) $employeeId, $targetAssignment['place_id']);
                        }
                        $requiredRestTimestamp = ((int) $previous['configured_duration_hours'] === 8)
                            ? (new DateTimeImmutable($previous['starts_at']))->getTimestamp() + 86400
                            : $previousEnd->getTimestamp() + 86400;
                        if ($currentStart->getTimestamp() < $requiredRestTimestamp) {
                            $hard[] = new RosterFinding(RosterRuleCode::MINIMUM_REST, $targetAssignment['occurrence_id'], (int) $employeeId, $targetAssignment['place_id']);
                        }
                    }
                }

                // The 48-hour post-fifth-day rule applies to the first later
                // assignment. A permitted manual sixth day is that exception;
                // do not invent another 48-hour rest after it.
                $currentStart = new DateTimeImmutable($firstForDate['starts_at']);
                if ($fifthDayEnd !== null && ! $postFifthRestEvaluated) {
                    if ($currentStart->getTimestamp() < (new DateTimeImmutable($fifthDayEnd))->getTimestamp() + 172800) {
                        foreach ($dateAssignments as $assignment) {
                            if ($assignment['is_target'] ?? false) {
                                $warnings[] = new RosterFinding(RosterRuleCode::REST_AFTER_FIFTH_DAY, $assignment['occurrence_id'], (int) $employeeId, $assignment['place_id']);
                            }
                        }
                    }
                    $postFifthRestEvaluated = true;
                }

                $consecutive = $lastWorkDate !== null
                    && (int) (new DateTimeImmutable($lastWorkDate))->diff(new DateTimeImmutable($date))->days === 1;
                if (! $consecutive) {
                    $workStreakLength = 0;
                    $fifthDayEnd = null;
                    $postFifthRestEvaluated = false;
                }
                $workStreakLength++;
                if ($workStreakLength === 5) {
                    $fifthDayEnd = $lastForDate['ends_at'];
                    $postFifthRestEvaluated = false;
                } elseif ($workStreakLength > 5) {
                    foreach ($dateAssignments as $assignment) {
                        if ($assignment['is_target'] ?? false) {
                            $warnings[] = new RosterFinding(RosterRuleCode::CONSECUTIVE_WORKDAYS, $assignment['occurrence_id'], (int) $employeeId, $assignment['place_id']);
                        }
                    }
                }
                $lastWorkDate = $date;

                foreach ($dateAssignments as $assignment) {
                    $previous = $assignment;
                }
            }
        }
    }

    private function validateNightLimits(array $assignments, string $targetMonth, array &$hard): void
    {
        $byEmployee = [];
        foreach ($assignments as $assignment) {
            if ($assignment['is_night']) {
                $byEmployee[(string) $assignment['employee_id']][] = $assignment;
            }
        }
        foreach ($byEmployee as $employeeId => $nights) {
            usort($nights, fn (array $a, array $b): int => strcmp($a['roster_date'], $b['roster_date']));
            $monthNights = array_values(array_filter($nights, fn (array $a): bool => str_starts_with($a['roster_date'], $targetMonth)));
            foreach (array_slice($monthNights, 5) as $assignment) {
                $hard[] = new RosterFinding(RosterRuleCode::MONTHLY_NIGHTS, $assignment['occurrence_id'], (int) $employeeId, $assignment['place_id']);
            }
            $streak = [];
            $previousDate = null;
            foreach ($nights as $assignment) {
                $date = new DateTimeImmutable($assignment['roster_date']);
                if ($previousDate !== null && (int) $previousDate->diff($date)->days !== 1) {
                    $streak = [];
                }
                $streak[] = $assignment;
                if (count($streak) > 3 && ($assignment['is_target'] ?? false)) {
                    $hard[] = new RosterFinding(RosterRuleCode::CONSECUTIVE_NIGHTS, $assignment['occurrence_id'], (int) $employeeId, $assignment['place_id']);
                }
                $previousDate = $date;
            }
        }
    }

    private function validateHourCaps(array $assignments, array $calendar, string $targetMonth, array &$hard, array &$warnings): array
    {
        $weekly = [];
        $monthly = [];
        foreach ($assignments as $assignment) {
            foreach ($this->hourAllocator->parts($assignment) as $part) {
                $month = $part['month'];
                $week = $part['week'];
                $key = (string) $assignment['employee_id'];
                $entry = ['hours' => $part['hours'], 'assignment' => $assignment, 'target_month_part' => $month === $targetMonth];
                $weekly[$key][$week][] = $entry;
                if ($targetMonth === '' || $month === $targetMonth || ($assignment['is_target'] ?? false)) {
                    $monthly[$key][$month][] = $entry;
                }
            }
        }
        foreach ($weekly as $employeeId => $weeks) {
            foreach ($weeks as $week => $entries) {
                $hours = array_sum(array_column($entries, 'hours'));
                if ($hours > 48.000001) {
                    $relevant = array_filter($entries, fn (array $entry): bool => ($entry['assignment']['is_target'] ?? false) || $entry['target_month_part']);
                    $affected = [];
                    foreach ($relevant as $entry) {
                        $assignment = $entry['assignment'];
                        $affected[(string) $assignment['occurrence_id'].'|'.(string) $assignment['place_id']] = $assignment;
                    }
                    foreach ($affected as $assignment) {
                        $warnings[] = new RosterFinding(RosterRuleCode::WEEKLY_CAP, $assignment['occurrence_id'], (int) $employeeId, $assignment['place_id'], ['week' => $week, 'hours' => $hours]);
                    }
                }
            }
        }
        $workdays = [];
        foreach ($calendar as $date => $day) {
            $month = substr($date, 0, 7);
            if (! ($day['is_weekend'] ?? false) && ! ($day['is_legal_holiday'] ?? false)) {
                $workdays[$month] = ($workdays[$month] ?? 0) + 1;
            }
        }
        foreach ($monthly as $employeeId => $months) {
            foreach ($months as $month => $entries) {
                $hours = array_sum(array_column($entries, 'hours'));
                $cap = 8 * ($workdays[$month] ?? 0);
                $hasTargetAssignment = collect($entries)->contains(fn (array $entry): bool => (bool) ($entry['assignment']['is_target'] ?? false));
                if (($targetMonth === '' || $month === $targetMonth || $hasTargetAssignment) && $hours > $cap + 0.000001) {
                    $affected = [];
                    foreach ($entries as $entry) {
                        $assignment = $entry['assignment'];
                        $affected[(string) $assignment['occurrence_id'].'|'.(string) $assignment['place_id']] = $assignment;
                    }
                    foreach ($affected as $assignment) {
                        $hard[] = new RosterFinding(RosterRuleCode::MONTHLY_CAP, $assignment['occurrence_id'], (int) $employeeId, $assignment['place_id'], ['month' => $month, 'hours' => $hours, 'cap' => $cap]);
                    }
                }
            }
        }

        return $this->hourAllocator->monthlyTotals($assignments, $targetMonth);
    }

    private function finding(string $code, array $occurrence, ?array $place = null, array $details = []): RosterFinding
    {
        return new RosterFinding($code, isset($occurrence['occurrence_id']) ? (string) $occurrence['occurrence_id'] : null,
            isset($place['assigned_employee_id']) ? (int) $place['assigned_employee_id'] : null,
            isset($place['place_id']) ? (string) $place['place_id'] : null, $details);
    }

    /** @param array<int, RosterFinding> $findings @return array<int, RosterFinding> */
    private function ordered(array $findings): array
    {
        usort($findings, fn (RosterFinding $a, RosterFinding $b): int => [$a->code, $a->occurrenceId ?? '', $a->employeeId ?? 0, $a->placeId ?? '', serialize($a->details)]
            <=> [$b->code, $b->occurrenceId ?? '', $b->employeeId ?? 0, $b->placeId ?? '', serialize($b->details)]);

        return $findings;
    }
}
