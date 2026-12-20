<?php

namespace Tests\Unit;

use App\Services\WholeRosterValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Fixtures\WholeRosterFixtures as Fixtures;

class WholeRosterValidatorTest extends TestCase
{
    public function test_a_valid_assigned_brancardier_concediu_has_one_explicit_shared_care_fallback(): void
    {
        $snapshot = Fixtures::snapshot([
            Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier', [], ['C']), Fixtures::employee(4, 'infirmier'),
        ], [Fixtures::brancardierOccurrence()]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertSame([], $result->hardViolations);
        $this->assertSame([], $result->shortages);
    }

    public function test_missing_fallback_place_is_reported_when_designated_assigned_brancardier_has_concediu(): void
    {
        $occurrence = Fixtures::brancardierOccurrence(true, false);
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier', [], ['C'])], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('fallback.place_missing', $this->codes($result->hardViolations));
    }

    public function test_assigned_brancardier_with_concediu_triggers_fallback_without_a_designated_employee(): void
    {
        $occurrence = Fixtures::brancardierOccurrence();
        $occurrence['staffing_requirements'][0]['designated_employee_id'] = null;
        $occurrence['staffing_places'][0]['designated_employee_id'] = null;
        $snapshot = Fixtures::snapshot([
            Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier', [], ['C']), Fixtures::employee(4, 'infirmier'),
        ], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertSame([], $result->hardViolations);
        $this->assertSame([], $result->shortages);
    }

    public function test_fallback_with_wrong_source_requirement_is_reported_as_invalid(): void
    {
        $occurrence = Fixtures::brancardierOccurrence();
        $fallbackIndex = array_key_last($occurrence['staffing_places']);
        $occurrence['staffing_places'][$fallbackIndex]['fallback_source_requirement_id'] = 'wrong-requirement';
        $snapshot = Fixtures::snapshot([
            Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier', [], ['C']), Fixtures::employee(4, 'infirmier'),
        ], [$occurrence]);

        $this->assertContains('fallback.invalid', $this->codes((new WholeRosterValidator)->validate($snapshot)->hardViolations));
    }

    public function test_fallback_is_incorrect_when_trigger_is_absent_or_source_place_is_unassigned(): void
    {
        $occurrence = Fixtures::brancardierOccurrence(false, true);
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier')], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('fallback.unexpected', $this->codes($result->hardViolations));
    }

    public function test_duplicate_fallback_places_for_one_source_are_reported(): void
    {
        $occurrence = Fixtures::brancardierOccurrence();
        $duplicate = $occurrence['staffing_places'][3];
        $duplicate['place_id'] = 'care-fallback-2';
        $occurrence['staffing_places'][] = $duplicate;
        $snapshot = Fixtures::snapshot([
            Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier', [], ['C']), Fixtures::employee(4, 'infirmier'),
        ], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('fallback.duplicate', $this->codes($result->hardViolations));
    }

    public function test_fallback_place_uses_shared_care_role_eligibility(): void
    {
        foreach (['infirmier', 'ingrijitor'] as $role) {
            $occurrence = Fixtures::brancardierOccurrence();
            $fallbackIndex = array_key_last($occurrence['staffing_places']);
            $occurrence['staffing_places'][$fallbackIndex]['assigned_employee_id'] = 4;
            $snapshot = Fixtures::snapshot([
                Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier', [], ['C']), Fixtures::employee(4, $role),
            ], [$occurrence]);
            $this->assertSame([], (new WholeRosterValidator)->validate($snapshot)->hardViolations);
        }
    }

    public function test_shared_care_places_accept_both_roles_and_keep_monthly_night_cap(): void
    {
        foreach (['infirmier', 'ingrijitor'] as $role) {
            $dayPlace = Fixtures::occurrence();
            $dayPlace['staffing_requirements'][0]['eligible_role_codes'] = ['infirmier', 'ingrijitor'];
            $dayPlace['staffing_places'][0]['eligible_role_codes'] = ['infirmier', 'ingrijitor'];
            $dayResult = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee(1, $role)], [$dayPlace]));
            $this->assertSame([], $dayResult->hardViolations, $role);

            $nights = [];
            foreach ([2, 4, 6, 8, 10, 12] as $day) {
                $night = $this->nightOccurrence(sprintf('2027-01-%02d', $day), $role.'-night-'.$day);
                $night['staffing_requirements'][0]['eligible_role_codes'] = ['infirmier', 'ingrijitor'];
                $night['staffing_places'][0]['eligible_role_codes'] = ['infirmier', 'ingrijitor'];
                $nights[] = $night;
            }
            $nightResult = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee(1, $role)], $nights));

            $codes = $this->codes($nightResult->hardViolations);
            $this->assertNotContains('assignment.role_mismatch', $codes, $role);
            $this->assertContains('night.monthly_limit', $codes, $role);
        }
    }

    public function test_head_nurse_can_cover_regular_assistant_places_on_every_pattern_except_s1(): void
    {
        $patterns = [
            'S1' => ['weekday_morning', ['asistent-medical']],
            'S2' => ['weekday_afternoon', ['asistent-medical', 'asistenta-sefa']],
            'S3' => ['weekday_night', ['asistent-medical', 'asistenta-sefa']],
            'D12' => ['weekend_morning', ['asistent-medical', 'asistenta-sefa']],
            'N12' => ['weekend_night', ['asistent-medical', 'asistenta-sefa']],
        ];

        foreach ($patterns as $label => [$code, $eligible]) {
            $occurrence = Fixtures::occurrence();
            $occurrence['shift_code'] = $code;
            $occurrence['staffing_requirements'][0]['eligible_role_codes'] = $eligible;
            $occurrence['staffing_places'][0]['eligible_role_codes'] = $eligible;
            $occurrence['staffing_places'][0]['assigned_employee_id'] = 1;
            $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee(1, 'asistenta-sefa')], [$occurrence]));

            if ($label === 'S1') {
                $this->assertContains('assignment.role_mismatch', $this->codes($result->hardViolations), $label);
                $this->assertSame([], $result->shortages, 'Assigned but ineligible fixture should not be misreported as an unfilled place.');
            } else {
                $this->assertSame([], $result->hardViolations, $label);
                $this->assertSame([], $result->shortages, $label);
            }
        }
    }

    public function test_pre_generation_substitution_requires_the_designated_role_mark_and_matching_qualification(): void
    {
        foreach ([['asistenta-sefa', 'head_nurse_substitute'], ['registrator', 'registrar_substitute']] as [$role, $qualification]) {
            $occurrence = Fixtures::occurrence();
            $occurrence['staffing_requirements'][0]['eligible_role_codes'] = [$role, 'asistent-medical'];
            $occurrence['staffing_requirements'][0]['designated_role_code'] = $role;
            $occurrence['staffing_requirements'][0]['substitute_role_code'] = 'asistent-medical';
            $occurrence['staffing_requirements'][0]['substitute_qualification_code'] = $qualification;
            $occurrence['staffing_requirements'][0]['designated_employee_id'] = null;
            $occurrence['staffing_places'][0]['eligible_role_codes'] = [$role, 'asistent-medical'];
            $occurrence['staffing_places'][0]['designated_role_code'] = $role;
            $occurrence['staffing_places'][0]['substitute_role_code'] = 'asistent-medical';
            $occurrence['staffing_places'][0]['substitute_qualification_code'] = $qualification;
            $occurrence['staffing_places'][0]['designated_employee_id'] = null;
            $occurrence['staffing_places'][0]['assigned_employee_id'] = 2;

            $withoutMark = Fixtures::snapshot([Fixtures::employee(1, $role), Fixtures::employee(2, 'asistent-medical', [$qualification])], [$occurrence]);
            $this->assertContains('assignment.designated_employee_required', $this->codes((new WholeRosterValidator)->validate($withoutMark)->hardViolations), $role);

            $withMark = Fixtures::snapshot([Fixtures::employee(1, $role, [], ['C']), Fixtures::employee(2, 'asistent-medical', [$qualification])], [$occurrence]);
            $this->assertSame([], (new WholeRosterValidator)->validate($withMark)->hardViolations, $role);

            $withoutQualification = Fixtures::snapshot([Fixtures::employee(1, $role, [], ['C']), Fixtures::employee(2, 'asistent-medical')], [$occurrence]);
            $this->assertContains('assignment.qualification_missing', $this->codes((new WholeRosterValidator)->validate($withoutQualification)->hardViolations), $role);
        }
    }

    public function test_designated_employee_scheduled_for_a_different_same_date_shift_activates_qualified_substitution(): void
    {
        foreach ([['asistenta-sefa', 'head_nurse_substitute'], ['registrator', 'registrar_substitute']] as [$role, $qualification]) {
            $target = Fixtures::occurrence();
            $target['staffing_requirements'][0] = array_replace($target['staffing_requirements'][0], [
                'eligible_role_codes' => [$role, 'asistent-medical'],
                'designated_role_code' => $role,
                'designated_employee_id' => 1,
                'substitute_role_code' => 'asistent-medical',
                'substitute_qualification_code' => $qualification,
            ]);
            $target['staffing_places'][0] = array_replace($target['staffing_places'][0], [
                'eligible_role_codes' => [$role, 'asistent-medical'],
                'designated_role_code' => $role,
                'designated_employee_id' => 1,
                'substitute_role_code' => 'asistent-medical',
                'substitute_qualification_code' => $qualification,
                'assigned_employee_id' => 2,
            ]);
            $otherShift = Fixtures::occurrence([
                'occurrence_id' => 'occ-other',
                'shift_code' => 'weekday_night',
                'shift_period' => 'night',
                'is_night' => true,
                'scheduled_start_local' => '2027-01-04T23:00:00',
                'scheduled_end_local' => '2027-01-05T07:00:00',
                'starts_at' => '2027-01-04T23:00:00+02:00',
                'ends_at' => '2027-01-05T07:00:00+02:00',
            ]);
            $otherShift['staffing_places'][0]['assigned_employee_id'] = 1;

            $snapshot = Fixtures::snapshot([
                Fixtures::employee(1, $role),
                Fixtures::employee(2, 'asistent-medical', [$qualification]),
            ], [$target, $otherShift]);
            $codes = $this->codes((new WholeRosterValidator)->validate($snapshot)->hardViolations);

            $this->assertNotContains('assignment.designated_employee_required', $codes, $role);
            $this->assertNotContains('assignment.qualification_missing', $codes, $role);
        }
    }

    public function test_unassigned_place_is_a_shortage_and_not_a_fallback_trigger(): void
    {
        $occurrence = Fixtures::brancardierOccurrence(false, false);
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier')], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertSame([], $result->hardViolations);
        $this->assertNotEmpty($result->shortages);
    }

    public function test_full_partial_and_empty_coverage_remain_valid_with_place_level_shortages(): void
    {
        $full = (new WholeRosterValidator)->validate(Fixtures::snapshot());
        $this->assertSame([], $full->shortages);

        $partialOccurrence = Fixtures::occurrence();
        $partialOccurrence['staffing_requirements'][0]['required_count'] = 2;
        $unfilled = $partialOccurrence['staffing_places'][0];
        $unfilled['place_id'] = 'place-2';
        $unfilled['assigned_employee_id'] = null;
        $partialOccurrence['staffing_places'][] = $unfilled;
        $partial = (new WholeRosterValidator)->validate(Fixtures::snapshot([], [$partialOccurrence]));
        $this->assertTrue($partial->isValid());
        $this->assertCount(1, $partial->shortages);

        $emptyOccurrence = Fixtures::occurrence();
        $emptyOccurrence['staffing_places'][0]['assigned_employee_id'] = null;
        $empty = (new WholeRosterValidator)->validate(Fixtures::snapshot([], [$emptyOccurrence]));
        $this->assertTrue($empty->isValid());
        $this->assertCount(1, $empty->shortages);
    }

    public function test_fallback_with_incomplete_shared_care_eligibility_is_invalid(): void
    {
        $occurrence = Fixtures::brancardierOccurrence();
        $fallbackIndex = array_key_last($occurrence['staffing_places']);
        $occurrence['staffing_places'][$fallbackIndex]['eligible_role_codes'] = ['ingrijitor'];
        $snapshot = Fixtures::snapshot([
            Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'ingrijitor'), Fixtures::employee(3, 'brancardier', [], ['C']), Fixtures::employee(4, 'infirmier'),
        ], [$occurrence]);

        $this->assertContains('fallback.invalid', $this->codes((new WholeRosterValidator)->validate($snapshot)->hardViolations));
    }

    #[DataProvider('restThresholds')]
    public function test_rest_is_checked_immediately_before_at_and_after_each_rule_threshold(array $previous, string $nextStartsAt, bool $violates): void
    {
        $first = Fixtures::occurrence($previous);
        $secondDate = substr($nextStartsAt, 0, 10);
        $second = Fixtures::occurrence([
            'occurrence_id' => 'next', 'roster_date' => $secondDate, 'starts_at' => $nextStartsAt,
            'ends_at' => (new \DateTimeImmutable($nextStartsAt))->modify('+8 hours')->format('Y-m-d\TH:i:sP'),
            'scheduled_start_local' => $secondDate.'T07:00:00', 'scheduled_end_local' => $secondDate.'T15:00:00',
        ]);
        $second['staffing_places'][0]['place_id'] = 'place-next';
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], [$first, $second]));
        $hasViolation = in_array('rest.minimum_interval', $this->codes($result->hardViolations), true);

        $this->assertSame($violates, $hasViolation);
    }

    public static function restThresholds(): array
    {
        $eight = ['roster_date' => '2027-01-04', 'starts_at' => '2027-01-04T07:00:00+02:00', 'ends_at' => '2027-01-04T15:00:00+02:00'];
        $twelve = ['roster_date' => '2027-01-02', 'configured_duration_hours' => 12, 'day_class' => 'weekend_holiday', 'starts_at' => '2027-01-02T07:00:00+02:00', 'ends_at' => '2027-01-02T19:00:00+02:00', 'scheduled_start_local' => '2027-01-02T07:00:00', 'scheduled_end_local' => '2027-01-02T19:00:00'];

        return [
            '8h immediately before' => [$eight, '2027-01-05T06:59:59+02:00', true],
            '8h exactly at' => [$eight, '2027-01-05T07:00:00+02:00', false],
            '8h immediately after' => [$eight, '2027-01-05T07:00:01+02:00', false],
            '12h immediately before' => [$twelve, '2027-01-03T18:59:59+02:00', true],
            '12h exactly at' => [$twelve, '2027-01-03T19:00:00+02:00', false],
            '12h immediately after' => [$twelve, '2027-01-03T19:00:01+02:00', false],
        ];
    }

    public function test_dst_elapsed_time_does_not_change_configured_hours_and_local_splits_preserve_total(): void
    {
        $cases = [
            ['2027-03-27', '2027-03-27T23:00:00+02:00', '2027-03-28T07:00:00+03:00', 8, 'weekday', 'night'],
            ['2027-10-30', '2027-10-30T23:00:00+03:00', '2027-10-31T07:00:00+02:00', 8, 'weekday', 'night'],
            ['2027-03-27', '2027-03-27T19:00:00+02:00', '2027-03-28T07:00:00+03:00', 12, 'weekend_holiday', 'night'],
            ['2027-10-30', '2027-10-30T19:00:00+03:00', '2027-10-31T07:00:00+02:00', 12, 'weekend_holiday', 'night'],
        ];
        foreach ($cases as [$date, $startsAt, $endsAt, $hours, $dayClass, $period]) {
            $nextDate = (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
            $startLocal = $hours === 8 ? $date.'T23:00:00' : $date.'T19:00:00';
            $endLocal = $nextDate.'T07:00:00';
            $occurrence = Fixtures::occurrence([
                'roster_date' => $date, 'starts_at' => $startsAt, 'ends_at' => $endsAt,
                'scheduled_start_local' => $startLocal, 'scheduled_end_local' => $endLocal,
                'configured_duration_hours' => $hours, 'day_class' => $dayClass, 'shift_period' => $period, 'is_night' => true,
            ]);
            $snapshot = Fixtures::snapshot([], [$occurrence], $this->calendarForMonths([substr($date, 0, 7), substr($nextDate, 0, 7)]));
            $snapshot['target_month'] = substr($date, 0, 7);
            $result = (new WholeRosterValidator)->validate($snapshot);
            $capFindings = array_values(array_filter($result->hardViolations, fn ($finding): bool => $finding->code === 'hours.monthly_cap'));
            $this->assertNotEmpty($capFindings);
            $this->assertEquals($hours, array_sum(array_column(array_map(fn ($finding): array => $finding->details, $capFindings), 'hours')));
        }

        $crossMonth = Fixtures::occurrence([
            'roster_date' => '2027-01-31', 'starts_at' => '2027-01-31T19:00:00+02:00', 'ends_at' => '2027-02-01T07:00:00+02:00',
            'scheduled_start_local' => '2027-01-31T19:00:00', 'scheduled_end_local' => '2027-02-01T07:00:00',
            'configured_duration_hours' => 12, 'day_class' => 'weekend_holiday', 'shift_period' => 'night', 'is_night' => true,
        ]);
        $splitSnapshot = Fixtures::snapshot([], [$crossMonth], $this->calendarForMonths(['2027-01', '2027-02']));
        $splitResult = (new WholeRosterValidator)->validate($splitSnapshot);
        $splitFindings = array_values(array_filter($splitResult->hardViolations, fn ($finding): bool => $finding->code === 'hours.monthly_cap'));
        $this->assertEquals([5.0, 7.0], array_values(array_map(fn ($finding): float => (float) $finding->details['hours'], $splitFindings)));
    }

    public function test_hard_mark_role_mismatch_and_shortage_are_separate_and_stably_ordered(): void
    {
        $occurrence = Fixtures::occurrence();
        $occurrence['staffing_requirements'][0]['required_count'] = 2;
        $second = $occurrence['staffing_places'][0];
        $second['place_id'] = 'place-2';
        $second['assigned_employee_id'] = null;
        $occurrence['staffing_places'][] = $second;
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'ingrijitor', [], ['C'])], [$occurrence]);

        $first = (new WholeRosterValidator)->validate($snapshot);
        $second = (new WholeRosterValidator)->validate($snapshot);

        $this->assertSame(['assignment.role_mismatch', 'planning.hard_mark'], $this->codes($first->hardViolations));
        $this->assertSame($this->codes($first->hardViolations), $this->codes($second->hardViolations));
        $this->assertCount(1, $first->shortages);
    }

    public function test_closure_occurrence_is_validated_normally_and_preferences_are_observations(): void
    {
        $occurrence = Fixtures::occurrence(['roster_date' => '2027-01-04']);
        $calendar = Fixtures::snapshot()['calendar'];
        $calendar[3]['is_closure'] = true;
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'asistent-medical', [], ['PD'])], [$occurrence], $calendar);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertTrue($result->isValid());
        $this->assertTrue($result->contextComplete);
        $this->assertNotEmpty($result->preferences);
    }

    public function test_closure_occurrence_with_a_hard_mark_still_reports_the_violation(): void
    {
        $calendar = Fixtures::snapshot()['calendar'];
        $calendar[3]['is_closure'] = true;
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee(1, 'asistent-medical', [], ['C'])], [Fixtures::occurrence()], $calendar));

        $this->assertContains('planning.hard_mark', $this->codes($result->hardViolations));
    }

    #[DataProvider('preferenceCases')]
    public function test_preferences_are_soft_observations_and_do_not_change_validity(string $mark, string $period, string $expectedCode): void
    {
        $occurrence = $this->occurrenceForPeriod($period);
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'asistent-medical', [], [$mark])], [$occurrence]);
        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertTrue($result->isValid());
        $this->assertContains($expectedCode, $this->codes($result->preferences));
        $this->assertSame([], $result->hardViolations);
    }

    public static function preferenceCases(): array
    {
        return [
            'PD match' => ['PD', 'morning', 'preference.match'],
            'PD mismatch' => ['PD', 'afternoon', 'preference.mismatch'],
            'PA match' => ['PA', 'afternoon', 'preference.match'],
            'PN match' => ['PN', 'night', 'preference.match'],
        ];
    }

    #[DataProvider('shiftPatterns')]
    public function test_configured_default_shift_patterns_are_accepted(array $shift): void
    {
        $occurrence = Fixtures::occurrence($shift);

        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([], [$occurrence]));

        $this->assertNotContains('shift.pattern_mismatch', $this->codes($result->hardViolations));
    }

    public static function shiftPatterns(): array
    {
        return [
            'weekday morning' => [['scheduled_start_local' => '2027-01-04T07:00:00', 'scheduled_end_local' => '2027-01-04T15:00:00', 'day_class' => 'weekday', 'shift_period' => 'morning', 'is_night' => false]],
            'weekday afternoon' => [['scheduled_start_local' => '2027-01-04T15:00:00', 'scheduled_end_local' => '2027-01-04T23:00:00', 'day_class' => 'weekday', 'shift_period' => 'afternoon', 'is_night' => false]],
            'weekday night' => [['scheduled_start_local' => '2027-01-04T23:00:00', 'scheduled_end_local' => '2027-01-05T07:00:00', 'day_class' => 'weekday', 'shift_period' => 'night', 'is_night' => true]],
            'weekend daytime' => [['roster_date' => '2027-01-02', 'configured_duration_hours' => 12, 'scheduled_start_local' => '2027-01-02T07:00:00', 'scheduled_end_local' => '2027-01-02T19:00:00', 'day_class' => 'weekend_holiday', 'shift_period' => 'morning', 'is_night' => false]],
            'weekend night' => [['roster_date' => '2027-01-02', 'configured_duration_hours' => 12, 'scheduled_start_local' => '2027-01-02T19:00:00', 'scheduled_end_local' => '2027-01-03T07:00:00', 'day_class' => 'weekend_holiday', 'shift_period' => 'night', 'is_night' => true]],
        ];
    }

    public function test_wrong_role_and_missing_qualification_are_hard_violations(): void
    {
        $occurrence = Fixtures::occurrence();
        $occurrence['staffing_places'][0]['required_qualification_codes'] = ['icu'];
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'medic-sef')], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('assignment.role_mismatch', $this->codes($result->hardViolations));
        $this->assertContains('assignment.qualification_missing', $this->codes($result->hardViolations));
    }

    public function test_duplicate_place_assignment_same_day_and_overlapping_intervals_are_reported(): void
    {
        $one = Fixtures::occurrence();
        $two = Fixtures::occurrence(['occurrence_id' => 'occ-2', 'starts_at' => '2027-01-04T14:00:00+02:00', 'ends_at' => '2027-01-04T22:00:00+02:00', 'scheduled_start_local' => '2027-01-04T14:00:00', 'scheduled_end_local' => '2027-01-04T22:00:00']);
        $two['staffing_places'][0]['place_id'] = 'place-2';
        $snapshot = Fixtures::snapshot([Fixtures::employee()], [$one, $two]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('assignment.same_roster_date', $this->codes($result->hardViolations));
        $this->assertContains('assignment.overlap', $this->codes($result->hardViolations));
    }

    public function test_eight_hour_rest_boundary_and_twelve_hour_actual_end_boundary(): void
    {
        $first = Fixtures::occurrence(['ends_at' => '2027-01-04T15:00:00+02:00']);
        $second = Fixtures::occurrence(['occurrence_id' => 'occ-2', 'roster_date' => '2027-01-05', 'starts_at' => '2027-01-05T06:59:59+02:00', 'ends_at' => '2027-01-05T14:59:59+02:00', 'scheduled_start_local' => '2027-01-05T06:59:59', 'scheduled_end_local' => '2027-01-05T14:59:59']);
        $second['staffing_places'][0]['place_id'] = 'place-2';
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], [$first, $second]));

        $this->assertContains('rest.minimum_interval', $this->codes($result->hardViolations));
    }

    public function test_configured_hours_and_context_completeness_are_separate_from_elapsed_time(): void
    {
        $occurrence = Fixtures::occurrence(['starts_at' => '2027-03-28T01:00:00+02:00', 'ends_at' => '2027-03-28T08:00:00+03:00', 'scheduled_start_local' => '2027-03-28T01:00:00', 'scheduled_end_local' => '2027-03-28T09:00:00']);
        $snapshot = Fixtures::snapshot([], [$occurrence]);
        $snapshot['boundary_context']['before'] = ['state' => 'unavailable', 'assignments' => []];

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertFalse($result->contextComplete);
        $this->assertContains('context.boundary_unavailable', $this->codes($result->contextFindings));
    }

    public function test_monthly_scheduled_hours_include_cross_month_portions_from_both_sides(): void
    {
        $target = Fixtures::occurrence([
            'roster_date' => '2027-01-31',
            'starts_at' => '2027-01-31T19:00:00+02:00',
            'ends_at' => '2027-02-01T07:00:00+02:00',
            'scheduled_start_local' => '2027-01-31T19:00:00',
            'scheduled_end_local' => '2027-02-01T07:00:00',
            'configured_duration_hours' => 12,
            'day_class' => 'weekend_holiday',
            'shift_period' => 'night',
            'is_night' => true,
        ]);
        $snapshot = Fixtures::snapshot([Fixtures::employee()], [$target]);
        $snapshot['boundary_context']['before'] = ['state' => 'complete', 'assignments' => [[
            'employee_id' => 1,
            'occurrence_id' => 'previous-month',
            'roster_date' => '2026-12-31',
            'starts_at' => '2026-12-31T19:00:00+02:00',
            'ends_at' => '2027-01-01T07:00:00+02:00',
            'scheduled_start_local' => '2026-12-31T19:00:00',
            'scheduled_end_local' => '2027-01-01T07:00:00',
            'configured_duration_hours' => 12,
            'is_night' => true,
            'place_id' => 'previous-place',
        ]]];
        $snapshot['boundary_context']['after'] = ['state' => 'complete', 'assignments' => []];

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertSame([1 => 12.0], $result->monthlyScheduledHours);
    }

    #[DataProvider('hardMarks')]
    public function test_each_hard_planning_mark_blocks_an_assignment(string $mark): void
    {
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee(1, 'asistent-medical', [], [$mark])]));
        $this->assertContains('planning.hard_mark', $this->codes($result->hardViolations));
    }

    public function test_overnight_planning_mark_is_evaluated_on_roster_start_date(): void
    {
        $occurrence = $this->nightOccurrence('2027-01-04', 'overnight-mark');
        $employee = Fixtures::employee(1, 'asistent-medical');
        $employee['planning_marks'] = [['date' => '2027-01-05', 'mark' => 'C']];
        $endDateMark = (new WholeRosterValidator)->validate(Fixtures::snapshot([$employee], [$occurrence]));
        $this->assertNotContains('planning.hard_mark', $this->codes($endDateMark->hardViolations));

        $employee['planning_marks'] = [['date' => '2027-01-04', 'mark' => 'C']];
        $startDateMark = (new WholeRosterValidator)->validate(Fixtures::snapshot([$employee], [$occurrence]));
        $this->assertContains('planning.hard_mark', $this->codes($startDateMark->hardViolations));
    }

    public static function hardMarks(): array
    {
        return ['leave' => ['C'], 'day off' => ['L'], 'event' => ['E']];
    }

    #[DataProvider('substitutionCases')]
    public function test_designated_employee_is_required_without_trigger_and_qualified_substitute_is_eligible_with_trigger(string $designatedRole, string $qualification): void
    {
        $occurrence = Fixtures::occurrence();
        $occurrence['staffing_requirements'][0]['eligible_role_codes'] = [$designatedRole, 'asistent-medical'];
        $occurrence['staffing_requirements'][0]['designated_employee_id'] = 1;
        $occurrence['staffing_requirements'][0]['substitute_qualification_code'] = $qualification;
        $occurrence['staffing_places'][0]['eligible_role_codes'] = [$designatedRole, 'asistent-medical'];
        $occurrence['staffing_places'][0]['designated_employee_id'] = 1;
        $occurrence['staffing_places'][0]['substitute_qualification_code'] = $qualification;
        $occurrence['staffing_places'][0]['assigned_employee_id'] = 2;
        $withoutTrigger = Fixtures::snapshot([Fixtures::employee(1, $designatedRole), Fixtures::employee(2, 'asistent-medical', [$qualification])], [$occurrence]);
        $this->assertContains('assignment.designated_employee_required', $this->codes((new WholeRosterValidator)->validate($withoutTrigger)->hardViolations));

        $withTrigger = Fixtures::snapshot([Fixtures::employee(1, $designatedRole, [], ['C']), Fixtures::employee(2, 'asistent-medical', [$qualification])], [$occurrence]);
        $result = (new WholeRosterValidator)->validate($withTrigger);
        $this->assertNotContains('assignment.designated_employee_required', $this->codes($result->hardViolations));
        $this->assertNotContains('assignment.qualification_missing', $this->codes($result->hardViolations));
    }

    public static function substitutionCases(): array
    {
        return ['Head Nurse' => ['asistenta-sefa', 'head_nurse_substitute'], 'Registrar' => ['registrator', 'registrar_substitute']];
    }

    public function test_three_regular_nurses_and_a_qualified_head_nurse_substitute_cover_morning_staffing(): void
    {
        $occurrence = Fixtures::occurrence();
        $occurrence['staffing_requirements'][0]['required_count'] = 3;
        foreach ([2, 3] as $id) {
            $occurrence['staffing_places'][] = array_replace($occurrence['staffing_places'][0], ['place_id' => 'place-'.$id, 'assigned_employee_id' => $id]);
        }
        $designated = ['requirement_id' => 'head-nurse', 'required_count' => 1, 'eligible_role_codes' => ['asistenta-sefa', 'asistent-medical'], 'required_qualification_codes' => [], 'designated_employee_id' => 5, 'substitute_role_code' => 'asistent-medical', 'substitute_qualification_code' => 'head_nurse_substitute'];
        $occurrence['staffing_requirements'][] = $designated;
        $occurrence['staffing_places'][] = $designated + ['place_id' => 'head-nurse-place', 'assigned_employee_id' => 4];
        $snapshot = Fixtures::snapshot([Fixtures::employee(1), Fixtures::employee(2), Fixtures::employee(3), Fixtures::employee(4, 'asistent-medical', ['head_nurse_substitute']), Fixtures::employee(5, 'asistenta-sefa', [], ['C'])], [$occurrence]);
        $result = (new WholeRosterValidator)->validate($snapshot);
        $this->assertSame([], $result->hardViolations);
        $this->assertSame([], $result->warnings);
        $this->assertSame([], $result->shortages);
    }

    public function test_substitute_without_required_qualification_is_rejected(): void
    {
        $occurrence = Fixtures::occurrence();
        $occurrence['staffing_requirements'][0]['eligible_role_codes'] = ['asistenta-sefa', 'asistent-medical'];
        $occurrence['staffing_requirements'][0]['designated_employee_id'] = 1;
        $occurrence['staffing_requirements'][0]['substitute_qualification_code'] = 'head_nurse_substitute';
        $occurrence['staffing_places'][0]['eligible_role_codes'] = ['asistenta-sefa', 'asistent-medical'];
        $occurrence['staffing_places'][0]['designated_employee_id'] = 1;
        $occurrence['staffing_places'][0]['substitute_qualification_code'] = 'head_nurse_substitute';
        $occurrence['staffing_places'][0]['assigned_employee_id'] = 2;
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'asistenta-sefa', [], ['C']), Fixtures::employee(2, 'asistent-medical')], [$occurrence]);

        $this->assertContains('assignment.qualification_missing', $this->codes((new WholeRosterValidator)->validate($snapshot)->hardViolations));
    }

    public function test_place_ids_are_unique_within_the_whole_snapshot(): void
    {
        $occurrence = Fixtures::occurrence();
        $occurrence['staffing_requirements'][0]['required_count'] = 2;
        $second = $occurrence['staffing_places'][0];
        $second['assigned_employee_id'] = 2;
        $occurrence['staffing_places'][] = $second;
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee(), Fixtures::employee(2)], [$occurrence]));

        $this->assertContains('coverage.place_id_duplicate', $this->codes($result->hardViolations));
    }

    public function test_five_consecutive_days_require_48_elapsed_hours_before_next_assignment(): void
    {
        $occurrences = [];
        for ($day = 4; $day <= 8; $day++) {
            $date = sprintf('2027-01-%02d', $day);
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'occ-'.$day, 'roster_date' => $date, 'starts_at' => $date.'T07:00:00+02:00', 'ends_at' => $date.'T15:00:00+02:00', 'scheduled_start_local' => $date.'T07:00:00', 'scheduled_end_local' => $date.'T15:00:00']);
            $occurrence['staffing_places'][0]['place_id'] = 'place-'.$day;
            $occurrences[] = $occurrence;
        }
        $nextDate = '2027-01-10';
        $next = Fixtures::occurrence(['occurrence_id' => 'next', 'roster_date' => $nextDate, 'starts_at' => $nextDate.'T14:59:59+02:00', 'ends_at' => $nextDate.'T22:59:59+02:00', 'scheduled_start_local' => $nextDate.'T07:00:00', 'scheduled_end_local' => $nextDate.'T15:00:00']);
        $next['staffing_places'][0]['place_id'] = 'place-next';
        $occurrences[] = $next;
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $occurrences));

        $this->assertContains('rest.after_five_days', $this->codes($result->warnings));
        $this->assertSame([], $this->codes($result->hardViolations));

        $next['starts_at'] = '2027-01-10T15:00:00+02:00';
        $next['ends_at'] = '2027-01-10T23:00:00+02:00';
        $occurrences[array_key_last($occurrences)] = $next;
        $exact = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $occurrences));
        $this->assertNotContains('rest.after_five_days', $this->codes($exact->warnings));
    }

    public function test_seventh_day_does_not_invent_a_new_48_hour_rest_rule_after_day_six(): void
    {
        $occurrences = [];
        for ($day = 4; $day <= 9; $day++) {
            $date = sprintf('2027-01-%02d', $day);
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'streak-'.$day, 'roster_date' => $date, 'starts_at' => $date.'T07:00:00+02:00', 'ends_at' => $date.'T15:00:00+02:00', 'scheduled_start_local' => $date.'T07:00:00', 'scheduled_end_local' => $date.'T15:00:00']);
            $occurrence['staffing_places'][0]['place_id'] = 'streak-place-'.$day;
            $occurrences[] = $occurrence;
        }
        $date = '2027-01-10';
        $seventh = Fixtures::occurrence(['occurrence_id' => 'seventh', 'roster_date' => $date, 'starts_at' => $date.'T07:00:00+02:00', 'ends_at' => $date.'T19:00:00+02:00', 'scheduled_start_local' => $date.'T07:00:00', 'scheduled_end_local' => $date.'T19:00:00', 'configured_duration_hours' => 12, 'day_class' => 'weekend_holiday']);
        $seventh['staffing_places'][0]['place_id'] = 'seventh-place';
        $occurrences[] = $seventh;

        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $occurrences));
        $restAfterFifth = array_values(array_filter($result->warnings, fn ($finding): bool => $finding->code === 'rest.after_five_days'));

        $this->assertCount(1, $restAfterFifth);
        $this->assertSame('streak-9', $restAfterFifth[0]->occurrenceId);
        $this->assertSame([], $this->codes($result->hardViolations));
    }

    public function test_weekly_cap_is_a_manual_warning_while_monthly_cap_remains_blocking(): void
    {
        $weekly = [];
        foreach (range(4, 10) as $day) {
            $date = sprintf('2027-01-%02d', $day);
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'weekly-'.$day, 'roster_date' => $date, 'starts_at' => $date.'T07:00:00+02:00', 'ends_at' => $date.'T15:00:00+02:00', 'scheduled_start_local' => $date.'T07:00:00', 'scheduled_end_local' => $date.'T15:00:00']);
            $occurrence['staffing_places'][0]['place_id'] = 'weekly-place-'.$day;
            $weekly[] = $occurrence;
        }
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $weekly));

        $this->assertContains('hours.weekly_cap', $this->codes($result->warnings));
        $this->assertNotContains('hours.weekly_cap', $this->codes($result->hardViolations));
        $this->assertTrue($result->isValid());

        $monthly = [];
        foreach (range(1, 22) as $day) {
            $date = sprintf('2027-01-%02d', $day);
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'monthly-'.$day, 'roster_date' => $date, 'starts_at' => $date.'T07:00:00+02:00', 'ends_at' => $date.'T15:00:00+02:00', 'scheduled_start_local' => $date.'T07:00:00', 'scheduled_end_local' => $date.'T15:00:00']);
            $occurrence['staffing_places'][0]['place_id'] = 'monthly-place-'.$day;
            $monthly[] = $occurrence;
        }
        $monthlyResult = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $monthly));
        $this->assertContains('hours.monthly_cap', $this->codes($monthlyResult->hardViolations));
    }

    #[DataProvider('historicalMonthTransitions')]
    public function test_historical_only_violations_do_not_make_a_later_month_invalid(string $targetMonth, string $historyStart): void
    {
        $snapshot = Fixtures::snapshot();
        $snapshot['target_month'] = $targetMonth;
        $snapshot['occurrences'] = [];
        $snapshot['boundary_context']['before']['assignments'] = [];
        $firstDate = new \DateTimeImmutable($historyStart, new \DateTimeZone('Europe/Bucharest'));
        for ($offset = 0; $offset < 7; $offset++) {
            $localStart = $firstDate->modify("+{$offset} days");
            $localEnd = $localStart->modify('+8 hours');
            $date = $localStart->format('Y-m-d');
            $snapshot['boundary_context']['before']['assignments'][] = [
                'employee_id' => 1, 'occurrence_id' => 'historical-'.$offset, 'roster_date' => $date,
                'starts_at' => $localStart->format(DATE_ATOM), 'ends_at' => $localEnd->format(DATE_ATOM),
                'scheduled_start_local' => $localStart->format('Y-m-d\\TH:i:s'), 'scheduled_end_local' => $localEnd->format('Y-m-d\\TH:i:s'),
                'configured_duration_hours' => 8, 'is_night' => false,
            ];
        }

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertTrue($result->isValid());
        $this->assertSame([], $result->warnings);
        $this->assertSame([], $result->hardViolations);
    }

    public static function historicalMonthTransitions(): array
    {
        return [
            'year boundary' => ['2026-01', '2025-12-25'],
            'February boundary' => ['2027-02', '2027-01-25'],
            'leap February boundary' => ['2028-03', '2028-02-23'],
            'spring daylight-saving transition' => ['2027-04', '2027-03-25'],
            'autumn daylight-saving transition' => ['2027-11', '2027-10-25'],
        ];
    }

    public function test_four_consecutive_nights_and_six_monthly_nights_exceed_separate_limits(): void
    {
        $consecutive = [];
        foreach (range(4, 7) as $day) {
            $date = sprintf('2027-01-%02d', $day);
            $consecutive[] = $this->nightOccurrence($date, 'night-'.$day);
        }
        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $consecutive));
        $this->assertContains('night.consecutive_limit', $this->codes($result->hardViolations));

        $spaced = [];
        foreach ([2, 4, 6, 8, 10, 12] as $day) {
            $date = sprintf('2027-01-%02d', $day);
            $spaced[] = $this->nightOccurrence($date, 'spaced-'.$day);
        }
        $spacedResult = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $spaced));
        $this->assertContains('night.monthly_limit', $this->codes($spacedResult->hardViolations));
    }

    public function test_weekly_and_monthly_caps_use_configured_hours(): void
    {
        $below = [];
        foreach (range(1, 5) as $index) {
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'below-'.$index]);
            $occurrence['staffing_places'][0]['place_id'] = 'below-place-'.$index;
            $below[] = $occurrence;
        }
        $belowResult = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $below));
        $this->assertNotContains('hours.weekly_cap', $this->codes($belowResult->hardViolations));

        $weekly = [];
        foreach (range(1, 6) as $index) {
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'week-'.$index]);
            $occurrence['staffing_places'][0]['place_id'] = 'week-place-'.$index;
            $weekly[] = $occurrence;
        }
        $atLimit = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $weekly));
        $this->assertNotContains('hours.weekly_cap', $this->codes($atLimit->hardViolations));
        $extra = Fixtures::occurrence(['occurrence_id' => 'week-7']);
        $extra['staffing_places'][0]['place_id'] = 'week-place-7';
        $weekly[] = $extra;
        $weeklyResult = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $weekly));
        $this->assertContains('hours.weekly_cap', $this->codes($weeklyResult->warnings));

        $monthly = [];
        foreach (range(1, 21) as $index) {
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'month-'.$index]);
            $occurrence['staffing_places'][0]['place_id'] = 'month-place-'.$index;
            $monthly[] = $occurrence;
        }
        $monthAtLimit = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $monthly));
        $this->assertNotContains('hours.monthly_cap', $this->codes($monthAtLimit->hardViolations));
        $extraMonth = Fixtures::occurrence(['occurrence_id' => 'month-22']);
        $extraMonth['staffing_places'][0]['place_id'] = 'month-place-22';
        $monthly[] = $extraMonth;
        $monthlyResult = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $monthly));
        $this->assertContains('hours.monthly_cap', $this->codes($monthlyResult->hardViolations));
    }

    public function test_boundary_assignments_participate_in_rest_and_known_empty_context_is_complete(): void
    {
        $snapshot = Fixtures::snapshot();
        $snapshot['boundary_context']['before']['assignments'] = [[
            'employee_id' => 1, 'occurrence_id' => 'prior', 'roster_date' => '2027-01-03',
            'starts_at' => '2027-01-03T08:00:00+02:00', 'ends_at' => '2027-01-03T16:00:00+02:00',
            'scheduled_start_local' => '2027-01-03T07:00:00', 'scheduled_end_local' => '2027-01-03T15:00:00',
            'configured_duration_hours' => 8, 'is_night' => false,
        ]];
        $result = (new WholeRosterValidator)->validate($snapshot);
        $this->assertTrue($result->contextComplete);
        $this->assertContains('rest.minimum_interval', $this->codes($result->hardViolations));
    }

    public function test_after_boundary_assignment_participates_in_rest_validation(): void
    {
        $snapshot = Fixtures::snapshot();
        $snapshot['boundary_context']['after']['assignments'] = [[
            'employee_id' => 1, 'occurrence_id' => 'after', 'roster_date' => '2027-01-05',
            'starts_at' => '2027-01-05T06:59:59+02:00', 'ends_at' => '2027-01-05T14:59:59+02:00',
            'scheduled_start_local' => '2027-01-05T06:59:59', 'scheduled_end_local' => '2027-01-05T14:59:59',
            'configured_duration_hours' => 8, 'is_night' => false,
        ]];

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('rest.minimum_interval', $this->codes($result->hardViolations));
    }

    public function test_boundary_assignment_contributes_to_weekly_configured_hours(): void
    {
        $occurrences = [];
        foreach (range(1, 6) as $index) {
            $occurrence = Fixtures::occurrence([
                'occurrence_id' => 'current-'.$index, 'roster_date' => '2027-01-01',
                'starts_at' => '2027-01-01T07:00:00+02:00', 'ends_at' => '2027-01-01T15:00:00+02:00',
                'scheduled_start_local' => '2027-01-01T07:00:00', 'scheduled_end_local' => '2027-01-01T15:00:00',
            ]);
            $occurrence['staffing_places'][0]['place_id'] = 'current-place-'.$index;
            $occurrences[] = $occurrence;
        }
        $snapshot = Fixtures::snapshot([Fixtures::employee()], $occurrences);
        $snapshot['boundary_context']['before']['assignments'][] = [
            'employee_id' => 1, 'occurrence_id' => 'prior-week', 'roster_date' => '2026-12-31',
            'starts_at' => '2026-12-31T07:00:00+02:00', 'ends_at' => '2026-12-31T15:00:00+02:00',
            'scheduled_start_local' => '2026-12-31T07:00:00', 'scheduled_end_local' => '2026-12-31T15:00:00',
            'configured_duration_hours' => 8, 'is_night' => false,
        ];

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('hours.weekly_cap', $this->codes($result->warnings));
    }

    public function test_configured_hours_split_at_local_monday_midnight(): void
    {
        $occurrences = [];
        foreach (range(1, 7) as $index) {
            $occurrence = Fixtures::occurrence([
                'occurrence_id' => 'week-split-'.$index, 'roster_date' => '2027-01-03',
                'starts_at' => '2027-01-03T19:00:00+02:00', 'ends_at' => '2027-01-04T07:00:00+02:00',
                'scheduled_start_local' => '2027-01-03T19:00:00', 'scheduled_end_local' => '2027-01-04T07:00:00',
                'configured_duration_hours' => 12, 'day_class' => 'weekend_holiday', 'shift_period' => 'night', 'is_night' => true,
            ]);
            $occurrence['staffing_places'][0]['place_id'] = 'week-split-place-'.$index;
            $occurrences[] = $occurrence;
        }

        $result = (new WholeRosterValidator)->validate(Fixtures::snapshot([Fixtures::employee()], $occurrences));
        $weekly = array_values(array_filter($result->warnings, fn ($finding): bool => $finding->code === 'hours.weekly_cap'));

        $this->assertCount(7, $weekly);
        $this->assertSame('2027-01', $weekly[0]->details['week']);
        $this->assertEquals(49.0, $weekly[0]->details['hours']);
    }

    public function test_consecutive_night_limit_continues_across_month_boundary_and_monthly_count_uses_start_date(): void
    {
        $snapshot = Fixtures::snapshot();
        $snapshot['occurrences'] = [$this->nightOccurrence('2027-01-01', 'jan-night')];
        $snapshot['boundary_context']['before']['assignments'] = [];
        foreach (['2026-12-29', '2026-12-30', '2026-12-31'] as $index => $date) {
            $nextDate = (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
            $snapshot['boundary_context']['before']['assignments'][] = [
                'employee_id' => 1, 'occurrence_id' => 'dec-night-'.$index, 'roster_date' => $date,
                'starts_at' => $date.'T23:00:00+02:00', 'ends_at' => $nextDate.'T07:00:00+02:00',
                'scheduled_start_local' => $date.'T23:00:00', 'scheduled_end_local' => $nextDate.'T07:00:00',
                'configured_duration_hours' => 8, 'is_night' => true,
            ];
        }

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('night.consecutive_limit', $this->codes($result->hardViolations));
        $this->assertNotContains('night.monthly_limit', $this->codes($result->hardViolations));
    }

    public function test_consecutive_workday_streak_and_48_hour_rest_continue_across_month_boundary(): void
    {
        $snapshot = Fixtures::snapshot();
        $snapshot['occurrences'] = [];
        $snapshot['boundary_context']['before']['assignments'] = [];
        foreach ([['2026-12-30', 'before-1'], ['2026-12-31', 'before-2']] as [$date, $id]) {
            $snapshot['boundary_context']['before']['assignments'][] = [
                'employee_id' => 1, 'occurrence_id' => $id, 'roster_date' => $date,
                'starts_at' => $date.'T07:00:00+02:00', 'ends_at' => $date.'T15:00:00+02:00',
                'scheduled_start_local' => $date.'T07:00:00', 'scheduled_end_local' => $date.'T15:00:00',
                'configured_duration_hours' => 8, 'is_night' => false,
            ];
        }
        foreach (['2027-01-01', '2027-01-02', '2027-01-03'] as $index => $date) {
            $occurrence = Fixtures::occurrence(['occurrence_id' => 'jan-'.$index, 'roster_date' => $date, 'starts_at' => $date.'T07:00:00+02:00', 'ends_at' => $date.'T15:00:00+02:00', 'scheduled_start_local' => $date.'T07:00:00', 'scheduled_end_local' => $date.'T15:00:00']);
            $occurrence['staffing_places'][0]['place_id'] = 'jan-place-'.$index;
            $snapshot['occurrences'][] = $occurrence;
        }
        $nextDate = '2027-01-05';
        $next = Fixtures::occurrence(['occurrence_id' => 'jan-next', 'roster_date' => $nextDate, 'starts_at' => $nextDate.'T14:59:59+02:00', 'ends_at' => $nextDate.'T22:59:59+02:00', 'scheduled_start_local' => $nextDate.'T07:00:00', 'scheduled_end_local' => $nextDate.'T15:00:00']);
        $next['staffing_places'][0]['place_id'] = 'jan-place-next';
        $snapshot['occurrences'][] = $next;

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('rest.after_five_days', $this->codes($result->warnings));
    }

    public function test_calendar_holiday_is_excluded_from_monthly_workday_cap(): void
    {
        $snapshot = Fixtures::snapshot();
        foreach ($snapshot['calendar'] as &$day) {
            $day['is_weekend'] = true;
            $day['is_legal_holiday'] = false;
        }
        unset($day);
        $snapshot['calendar'][3]['is_weekend'] = false;
        $snapshot['calendar'][4]['is_weekend'] = false;
        $snapshot['calendar'][4]['is_legal_holiday'] = true;
        $one = Fixtures::occurrence(['occurrence_id' => 'holiday-cap-1']);
        $two = Fixtures::occurrence(['occurrence_id' => 'holiday-cap-2']);
        $two['staffing_places'][0]['place_id'] = 'holiday-cap-place-2';
        $snapshot['occurrences'] = [$one, $two];

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('hours.monthly_cap', $this->codes($result->hardViolations));
    }

    public function test_hard_violation_shortage_preference_and_incomplete_context_are_distinct(): void
    {
        $first = $this->occurrenceForPeriod('afternoon');
        $first['staffing_places'][0]['assigned_employee_id'] = 1;
        $second = Fixtures::occurrence(['occurrence_id' => 'hard']);
        $second['roster_date'] = '2027-01-05';
        $second['starts_at'] = '2027-01-05T07:00:00+02:00';
        $second['ends_at'] = '2027-01-05T15:00:00+02:00';
        $second['scheduled_start_local'] = '2027-01-05T07:00:00';
        $second['scheduled_end_local'] = '2027-01-05T15:00:00';
        $second['staffing_places'][0]['place_id'] = 'hard-place';
        $second['staffing_places'][0]['assigned_employee_id'] = 2;
        $third = Fixtures::occurrence(['occurrence_id' => 'vacant']);
        $third['roster_date'] = '2027-01-06';
        $third['starts_at'] = '2027-01-06T07:00:00+02:00';
        $third['ends_at'] = '2027-01-06T15:00:00+02:00';
        $third['scheduled_start_local'] = '2027-01-06T07:00:00';
        $third['scheduled_end_local'] = '2027-01-06T15:00:00';
        $third['staffing_places'][0]['place_id'] = 'vacant-place';
        $third['staffing_places'][0]['assigned_employee_id'] = null;
        $snapshot = Fixtures::snapshot([Fixtures::employee(1, 'asistent-medical', [], ['PD']), Fixtures::employee(2, 'asistent-medical', [], ['C'])], [$first, $second, $third]);
        $snapshot['employees'][1]['planning_marks'][0]['date'] = '2027-01-05';
        $snapshot['boundary_context']['after']['state'] = 'unavailable';

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertFalse($result->isValid());
        $this->assertSame(['planning.hard_mark'], $this->codes($result->hardViolations));
        $this->assertCount(1, $result->shortages);
        $this->assertSame(['preference.mismatch'], $this->codes($result->preferences));
        $this->assertFalse($result->contextComplete);
        $this->assertSame(['context.boundary_unavailable'], $this->codes($result->contextFindings));
    }

    /** @param array<int, mixed> $findings */
    private function codes(array $findings): array
    {
        return array_map(fn ($finding): string => $finding->code, $findings);
    }

    private function nightOccurrence(string $date, string $id): array
    {
        $nextDate = (new \DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d');
        $occurrence = Fixtures::occurrence([
            'occurrence_id' => $id, 'roster_date' => $date,
            'starts_at' => $date.'T23:00:00+02:00', 'ends_at' => $nextDate.'T07:00:00+02:00',
            'scheduled_start_local' => $date.'T23:00:00', 'scheduled_end_local' => $nextDate.'T07:00:00',
            'shift_period' => 'night', 'is_night' => true,
        ]);
        $occurrence['staffing_places'][0]['place_id'] = 'place-'.$id;

        return $occurrence;
    }

    private function occurrenceForPeriod(string $period): array
    {
        return match ($period) {
            'afternoon' => Fixtures::occurrence([
                'starts_at' => '2027-01-04T15:00:00+02:00', 'ends_at' => '2027-01-04T23:00:00+02:00',
                'scheduled_start_local' => '2027-01-04T15:00:00', 'scheduled_end_local' => '2027-01-04T23:00:00', 'shift_period' => 'afternoon',
            ]),
            'night' => $this->nightOccurrence('2027-01-04', 'period-night'),
            default => Fixtures::occurrence(),
        };
    }

    private function calendarForMonths(array $months): array
    {
        $days = [];
        foreach (array_unique($months) as $month) {
            $date = new \DateTimeImmutable($month.'-01');
            $end = $date->modify('last day of this month');
            while ($date <= $end) {
                $days[] = ['local_date' => $date->format('Y-m-d'), 'is_weekend' => true, 'is_legal_holiday' => false, 'is_closure' => false];
                $date = $date->modify('+1 day');
            }
        }

        return $days;
    }
}
