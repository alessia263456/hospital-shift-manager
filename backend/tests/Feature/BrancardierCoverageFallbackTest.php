<?php

namespace Tests\Feature;

use App\Services\StaffingRuleResolver;
use PHPUnit\Framework\TestCase;

class BrancardierCoverageFallbackTest extends TestCase
{
    public function test_zero_designated_role_count_creates_no_substitution_place(): void
    {
        $result = (new StaffingRuleResolver)->resolve(['asistenta-sefa' => ['required_count' => 0]], ['head_nurse_unavailable' => true]);

        $this->assertSame([], $result['substitutions']);
        $this->assertSame([], $result['shortages']);
    }

    public function test_head_nurse_and_registrar_substitution_requires_recorded_unavailability_and_matching_qualification(): void
    {
        $requirements = ['asistenta-sefa' => ['required_count' => 1], 'registrator' => ['required_count' => 1]];
        $notUnavailable = (new StaffingRuleResolver)->resolve($requirements, ['eligible_substitutes' => ['head_nurse_substitute' => 2, 'registrar_substitute' => 1]]);
        $this->assertSame([], $notUnavailable['substitutions']);

        $unassigned = (new StaffingRuleResolver)->resolve(['asistenta-sefa' => ['required_count' => 1]], [
            'unassigned_designated_places' => ['asistenta-sefa' => 1],
            'eligible_substitutes' => ['head_nurse_substitute' => 1],
        ]);
        $this->assertSame([], $unassigned['substitutions']);
        $this->assertSame(['asistenta-sefa' => 1], $unassigned['shortages']);

        $eligible = (new StaffingRuleResolver)->resolve($requirements, [
            'head_nurse_unavailable' => true,
            'registrar_unavailable' => true,
            'eligible_substitutes' => ['head_nurse_substitute' => 1, 'registrar_substitute' => 1],
        ]);
        $this->assertSame('head_nurse_substitute', $eligible['substitutions']['asistenta-sefa']['required_qualification']);
        $this->assertSame('registrar_substitute', $eligible['substitutions']['registrator']['required_qualification']);
        $this->assertSame([], $eligible['shortages']);
    }

    public function test_missing_eligible_substitute_reports_a_staffing_shortage(): void
    {
        $result = (new StaffingRuleResolver)->resolve(['registrator' => ['required_count' => 1]], ['registrar_unavailable' => true]);

        $this->assertSame(['registrator' => 1], $result['shortages']);
    }

    public function test_concediu_replaces_affected_brancardier_place_with_exactly_one_infirmier_place(): void
    {
        $result = (new StaffingRuleResolver)->resolve([
            'brancardier' => ['required_count' => 1],
            'infirmier' => ['required_count' => 1],
        ], ['brancardier_concediu_places' => 1]);

        $this->assertSame(0, $result['requirements']['brancardier']['required_count']);
        $this->assertSame(2, $result['requirements']['infirmier']['required_count']);
    }

    public function test_new_shared_care_requirement_receives_brancardier_fallback_place(): void
    {
        $result = (new StaffingRuleResolver)->resolve([
            'brancardier' => ['required_count' => 1],
            'ingrijitor' => ['required_count' => 2],
        ], ['brancardier_concediu_places' => 1]);

        $this->assertSame(0, $result['requirements']['brancardier']['required_count']);
        $this->assertSame(3, $result['requirements']['ingrijitor']['required_count']);
        $this->assertArrayNotHasKey('infirmier', $result['requirements']);
    }

    public function test_brancardier_fallback_applies_to_any_configured_count_and_does_not_activate_when_unassigned(): void
    {
        $resolver = new StaffingRuleResolver;
        $multiple = $resolver->resolve([
            'brancardier' => ['required_count' => 2],
            'infirmier' => ['required_count' => 3],
        ], ['brancardier_concediu_places' => 1]);
        $this->assertSame(1, $multiple['requirements']['brancardier']['required_count']);
        $this->assertSame(4, $multiple['requirements']['infirmier']['required_count']);

        $unassigned = $resolver->resolve([
            'brancardier' => ['required_count' => 1],
            'infirmier' => ['required_count' => 2],
        ], ['unassigned_brancardier_places' => 1]);
        $this->assertSame(1, $unassigned['requirements']['brancardier']['required_count']);
        $this->assertSame(2, $unassigned['requirements']['infirmier']['required_count']);
        $this->assertSame(['brancardier' => 1], $unassigned['shortages']);

        $zero = $resolver->resolve(['brancardier' => ['required_count' => 0], 'infirmier' => ['required_count' => 2]], ['brancardier_concediu_places' => 1]);
        $this->assertSame(0, $zero['requirements']['brancardier']['required_count']);
        $this->assertSame(2, $zero['requirements']['infirmier']['required_count']);
    }
}
