<?php

namespace Tests\Integration;

use App\Services\RosterOptimizationService;
use Tests\TestCase;
use Tests\Unit\Fixtures\WholeRosterFixtures as Fixtures;

class RosterSolverIntegrationTest extends TestCase
{
    public function test_laravel_sends_a_month_snapshot_to_the_real_solver_and_validates_the_response(): void
    {
        config(['services.roster_solver.url' => env('ROSTER_SOLVER_URL', 'http://solver:8000')]);

        $result = app(RosterOptimizationService::class)->optimize(Fixtures::snapshot());

        $this->assertSame('OPTIMAL', $result['solver']['status']);
        $this->assertTrue($result['solver']['optimality_proven']);
        $this->assertTrue($result['validation']->isValid());
        $this->assertSame([
            ['place_id' => 'place-1', 'employee_id' => 1],
        ], $result['solver']['assignments']);
        $this->assertSame(64, strlen($result['solver']['input_fingerprint']));
    }

    public function test_real_solver_accepts_each_role_for_a_shared_care_place(): void
    {
        config(['services.roster_solver.url' => env('ROSTER_SOLVER_URL', 'http://solver:8000')]);

        foreach (['infirmier', 'ingrijitor'] as $role) {
            $occurrence = Fixtures::occurrence();
            $occurrence['staffing_requirements'][0]['eligible_role_codes'] = ['infirmier', 'ingrijitor'];
            $occurrence['staffing_places'][0]['eligible_role_codes'] = ['infirmier', 'ingrijitor'];
            $snapshot = Fixtures::snapshot([Fixtures::employee(1, $role)], [$occurrence]);

            $result = app(RosterOptimizationService::class)->optimize($snapshot);

            $this->assertSame([
                ['place_id' => 'place-1', 'employee_id' => 1],
            ], $result['solver']['assignments'], $role);
            $this->assertTrue($result['validation']->isValid(), $role);
        }
    }
}
