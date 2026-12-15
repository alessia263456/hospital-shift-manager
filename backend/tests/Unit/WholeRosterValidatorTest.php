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
            Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'brancardier', [], ['C']), Fixtures::employee(3, 'ingrijitor'),
        ], [Fixtures::brancardierOccurrence()]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertSame([], $result->hardViolations);
        $this->assertSame([], $result->shortages);
    }

    public function test_missing_fallback_place_is_reported_when_designated_assigned_brancardier_has_concediu(): void
    {
        $occurrence = Fixtures::brancardierOccurrence(true, false);
        $snapshot = Fixtures::snapshot([Fixtures::employee(2, 'brancardier', [], ['C'])], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('fallback.place_missing', $this->codes($result->hardViolations));
    }

    public function test_fallback_is_incorrect_when_trigger_is_absent_or_source_place_is_unassigned(): void
    {
        $occurrence = Fixtures::brancardierOccurrence(false, true);
        $snapshot = Fixtures::snapshot([Fixtures::employee(2, 'brancardier')], [$occurrence]);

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
            Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'brancardier', [], ['C']), Fixtures::employee(3, 'ingrijitor'),
        ], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertContains('fallback.duplicate', $this->codes($result->hardViolations));
    }

    public function test_fallback_place_uses_shared_care_role_eligibility(): void
    {
        foreach (['infirmier', 'ingrijitor'] as $role) {
            $occurrence = Fixtures::brancardierOccurrence();
            $fallbackIndex = array_key_last($occurrence['staffing_places']);
            $occurrence['staffing_places'][$fallbackIndex]['assigned_employee_id'] = 3;
            $snapshot = Fixtures::snapshot([
                Fixtures::employee(1, 'infirmier'), Fixtures::employee(2, 'brancardier', [], ['C']), Fixtures::employee(3, $role),
            ], [$occurrence]);
            $this->assertSame([], (new WholeRosterValidator)->validate($snapshot)->hardViolations);
        }
    }

    public function test_unassigned_place_is_a_shortage_and_not_a_fallback_trigger(): void
    {
        $occurrence = Fixtures::brancardierOccurrence(false, false);
        $snapshot = Fixtures::snapshot([Fixtures::employee(2, 'brancardier')], [$occurrence]);

        $result = (new WholeRosterValidator)->validate($snapshot);

        $this->assertSame([], $result->hardViolations);
        $this->assertNotEmpty($result->shortages);
    }

    public function test_hard_mark_role_mismatch_and_shortage_are_separate_and_stably_ordered(): void
    {
        $occurrence = Fixtures::occurrence();
        $occurrence['staffing_places'][0]['assigned_employee_id'] = null;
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
        $this->assertNotEmpty($result->preferences);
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
            'weekend daytime' => [['scheduled_start_local' => '2027-01-02T07:00:00', 'scheduled_end_local' => '2027-01-02T19:00:00', 'day_class' => 'weekend_holiday', 'shift_period' => 'morning', 'is_night' => false]],
            'weekend night' => [['scheduled_start_local' => '2027-01-02T19:00:00', 'scheduled_end_local' => '2027-01-03T07:00:00', 'day_class' => 'weekend_holiday', 'shift_period' => 'night', 'is_night' => true]],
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

    /** @param array<int, mixed> $findings */
    private function codes(array $findings): array
    {
        return array_map(fn ($finding): string => $finding->code, $findings);
    }
}
