<?php

namespace Tests\Unit\Fixtures;

final class WholeRosterFixtures
{
    public static function employee(int $id = 1, string $role = 'asistent-medical', array $qualifications = [], array $marks = []): array
    {
        return [
            'employee_id' => $id,
            'professional_role_code' => $role,
            'qualification_codes' => $qualifications,
            'planning_marks' => array_map(fn (string $mark): array => ['date' => '2027-01-04', 'mark' => $mark], $marks),
        ];
    }

    public static function occurrence(array $overrides = []): array
    {
        return array_replace_recursive([
            'occurrence_id' => 'occ-1',
            'shift_code' => 'weekday_morning',
            'roster_date' => '2027-01-04',
            'starts_at' => '2027-01-04T07:00:00+02:00',
            'ends_at' => '2027-01-04T15:00:00+02:00',
            'scheduled_start_local' => '2027-01-04T07:00:00',
            'scheduled_end_local' => '2027-01-04T15:00:00',
            'configured_duration_hours' => 8,
            'day_class' => 'weekday',
            'shift_period' => 'morning',
            'is_night' => false,
            'staffing_requirements' => [[
                'requirement_id' => 'req-1',
                'required_count' => 1,
                'eligible_role_codes' => ['asistent-medical'],
                'required_qualification_codes' => [],
                'designated_employee_id' => null,
                'substitute_qualification_code' => null,
            ]],
            'staffing_places' => [[
                'place_id' => 'place-1',
                'requirement_id' => 'req-1',
                'eligible_role_codes' => ['asistent-medical'],
                'required_qualification_codes' => [],
                'designated_employee_id' => null,
                'substitute_qualification_code' => null,
                'assigned_employee_id' => 1,
                'replaced_by_place_id' => null,
                'fallback_kind' => null,
                'fallback_source_requirement_id' => null,
                'fallback_source_place_id' => null,
            ]],
        ], $overrides);
    }

    public static function snapshot(array $employees = [], array $occurrences = [], array $calendar = []): array
    {
        return [
            'schema_version' => 1,
            'target_month' => '2027-01',
            'timezone' => 'Europe/Bucharest',
            'employees' => $employees ?: [self::employee()],
            'occurrences' => $occurrences ?: [self::occurrence()],
            'calendar' => $calendar ?: array_map(fn (int $day): array => [
                'local_date' => sprintf('2027-01-%02d', $day),
                'is_weekend' => in_array($day, [2, 3, 9, 10, 16, 17, 23, 24, 30, 31], true),
                'is_legal_holiday' => false,
                'is_closure' => false,
            ], range(1, 31)),
            'boundary_context' => [
                'before' => ['state' => 'complete', 'assignments' => []],
                'after' => ['state' => 'complete', 'assignments' => []],
            ],
        ];
    }

    public static function brancardierOccurrence(bool $assigned = true, bool $fallback = true): array
    {
        $requirements = [
            ['requirement_id' => 'porter-req', 'required_count' => 1, 'eligible_role_codes' => ['brancardier'], 'required_qualification_codes' => [], 'designated_employee_id' => 3, 'substitute_qualification_code' => null],
            ['requirement_id' => 'care-req', 'required_count' => 2, 'eligible_role_codes' => ['infirmier', 'ingrijitor'], 'required_qualification_codes' => [], 'designated_employee_id' => null, 'substitute_qualification_code' => null],
        ];
        $places = [
            ['place_id' => 'porter-place', 'requirement_id' => 'porter-req', 'eligible_role_codes' => ['brancardier'], 'required_qualification_codes' => [], 'designated_employee_id' => 3, 'substitute_qualification_code' => null, 'assigned_employee_id' => $assigned ? 3 : null, 'replaced_by_place_id' => $fallback ? 'care-fallback-1' : null, 'fallback_kind' => null, 'fallback_source_requirement_id' => null, 'fallback_source_place_id' => null],
        ];
        for ($i = 1; $i <= 2; $i++) {
            $places[] = ['place_id' => 'care-place-'.$i, 'requirement_id' => 'care-req', 'eligible_role_codes' => ['infirmier', 'ingrijitor'], 'required_qualification_codes' => [], 'designated_employee_id' => null, 'substitute_qualification_code' => null, 'assigned_employee_id' => $i, 'replaced_by_place_id' => null, 'fallback_kind' => null, 'fallback_source_requirement_id' => null, 'fallback_source_place_id' => null];
        }
        if ($fallback) {
            $places[] = ['place_id' => 'care-fallback-1', 'requirement_id' => 'care-req', 'eligible_role_codes' => ['infirmier', 'ingrijitor'], 'required_qualification_codes' => [], 'designated_employee_id' => null, 'substitute_qualification_code' => null, 'assigned_employee_id' => 4, 'replaced_by_place_id' => null, 'fallback_kind' => 'brancardier_concediu', 'fallback_source_requirement_id' => 'porter-req', 'fallback_source_place_id' => 'porter-place'];
        }

        return self::occurrence(['staffing_requirements' => $requirements, 'staffing_places' => $places]);
    }
}
