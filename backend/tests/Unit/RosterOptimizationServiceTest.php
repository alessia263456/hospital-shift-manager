<?php

namespace Tests\Unit;

use App\Services\PrivateSolverClient;
use App\Services\RosterOptimizationService;
use App\Services\SolverRequestFactory;
use App\Services\WholeRosterValidator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;
use Tests\Unit\Fixtures\WholeRosterFixtures as Fixtures;

class RosterOptimizationServiceTest extends TestCase
{
    public function test_request_factory_canonicalizes_collections_and_fingerprints_the_input(): void
    {
        $snapshot = Fixtures::snapshot();
        $factory = new SolverRequestFactory;
        $first = $factory->make($snapshot);
        $second = $factory->make($snapshot);

        $this->assertSame(5, $first['schema_version']);
        $this->assertSame($first['input_fingerprint'], $second['input_fingerprint']);
        $this->assertSame('Europe/Bucharest', $first['timezone']);
        $this->assertSame([], $first['preserved_assignments']);
    }

    public function test_solver_request_v5_carries_premium_eligibility_and_objective_order(): void
    {
        $snapshot = Fixtures::snapshot();
        $snapshot['employees'][0]['shift_premium_eligible'] = true;
        $request = (new SolverRequestFactory)->make($snapshot);
        $this->assertTrue($request['employees'][0]['shift_premium_eligible']);
        $this->assertSame(['head_nurse_morning_places', 'completed_eligible_premium_patterns', 'filled_places', 'preferences'], $request['rules']['objective_order']);
    }

    public function test_canonical_order_is_independent_of_input_collection_order(): void
    {
        $employees = [Fixtures::employee(2), Fixtures::employee(1)];
        $occurrences = [
            Fixtures::occurrence([
                'occurrence_id' => 'occ-2', 'roster_date' => '2027-01-05',
                'starts_at' => '2027-01-05T07:00:00+02:00', 'ends_at' => '2027-01-05T15:00:00+02:00',
                'scheduled_start_local' => '2027-01-05T07:00:00', 'scheduled_end_local' => '2027-01-05T15:00:00',
                'staffing_places' => [['place_id' => 'place-2']],
            ]),
            Fixtures::occurrence(),
        ];
        $calendar = [
            ['local_date' => '2027-01-05', 'is_weekend' => false, 'is_legal_holiday' => false, 'is_closure' => false],
            ['local_date' => '2027-01-04', 'is_weekend' => false, 'is_legal_holiday' => false, 'is_closure' => false],
        ];
        $first = (new SolverRequestFactory)->make(Fixtures::snapshot($employees, $occurrences, $calendar));
        $second = (new SolverRequestFactory)->make(Fixtures::snapshot(array_reverse($employees), array_reverse($occurrences), array_reverse($calendar)));

        $this->assertSame($first['input_fingerprint'], $second['input_fingerprint']);
        $this->assertSame([1, 2], array_column($first['employees'], 'employee_id'));
        $this->assertSame(['2027-01-04', '2027-01-05'], array_column($first['calendar'], 'local_date'));
        $this->assertSame(['occ-1', 'occ-2'], array_column($first['occurrences'], 'occurrence_id'));
    }

    public function test_valid_solver_result_is_independently_validated(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        Http::fake(fn ($request) => Http::response([
            'schema_version' => 5,
            'assignments' => [['place_id' => 'place-1', 'employee_id' => 1]],
            'unfilled_places' => [],
            'status' => 'OPTIMAL',
            'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0],
            'context_complete' => true,
            'input_fingerprint' => $request->data()['input_fingerprint'],
            'solver_identity' => 'python3.12.16+ortools9.15.6755',
            'elapsed_ms' => 10,
        ]));

        $result = (new RosterOptimizationService(new SolverRequestFactory, new PrivateSolverClient, new WholeRosterValidator))->optimize(Fixtures::snapshot());

        $this->assertSame(1, $result['snapshot']['occurrences'][0]['staffing_places'][0]['assigned_employee_id']);
        $this->assertTrue($result['validation']->isValid());
    }

    public function test_rule_violating_solver_output_is_rejected(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        $snapshot = Fixtures::snapshot(
            [Fixtures::employee(1, 'asistent-medical', [], ['C'])],
            [Fixtures::occurrence(['staffing_places' => [['assigned_employee_id' => null]]])],
        );
        Http::fake(fn ($request) => Http::response([
            'schema_version' => 5,
            'assignments' => [['place_id' => 'place-1', 'employee_id' => 1]],
            'unfilled_places' => [],
            'status' => 'OPTIMAL',
            'optimality_proven' => true, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0],
            'context_complete' => true,
            'input_fingerprint' => $request->data()['input_fingerprint'],
            'solver_identity' => 'python3.12.16+ortools9.15.6755',
            'elapsed_ms' => 10,
        ]));

        $this->expectException(RuntimeException::class);
        (new RosterOptimizationService(new SolverRequestFactory, new PrivateSolverClient, new WholeRosterValidator))->optimize($snapshot);
    }

    public function test_valid_feasible_result_is_accepted_without_claiming_optimality(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        Http::fake(fn ($request) => Http::response([
            'schema_version' => 5,
            'assignments' => [['place_id' => 'place-1', 'employee_id' => 1]],
            'unfilled_places' => [],
            'status' => 'FEASIBLE',
            'optimality_proven' => false, 'objective_values' => ['filled_places' => 0, 'head_nurse_morning_places' => 0, 'completed_eligible_premium_patterns' => 0],
            'context_complete' => true,
            'input_fingerprint' => $request->data()['input_fingerprint'],
            'solver_identity' => 'python3.12.16+ortools9.15.6755',
            'elapsed_ms' => 10,
        ]));

        $result = (new RosterOptimizationService(new SolverRequestFactory, new PrivateSolverClient, new WholeRosterValidator))->optimize(Fixtures::snapshot());

        $this->assertSame('FEASIBLE', $result['solver']['status']);
        $this->assertFalse($result['solver']['optimality_proven']);
        $this->assertTrue($result['validation']->isValid());
    }

    public function test_malformed_solver_response_is_rejected(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        Http::fake(['solver:8000/v1/solve' => Http::response(['schema_version' => 3])]);

        $this->expectException(RuntimeException::class);
        (new PrivateSolverClient)->solve((new SolverRequestFactory)->make(Fixtures::snapshot()));
    }

    public function test_solver_client_rejects_v4_response_after_v5_upgrade(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        Http::fake(['solver:8000/v1/solve' => Http::response(['schema_version' => 4])]);

        $this->expectException(RuntimeException::class);
        (new PrivateSolverClient)->solve((new SolverRequestFactory)->make(Fixtures::snapshot()));
    }

    public function test_solver_timeout_is_reported_as_unavailable(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        Http::fake(fn () => throw new ConnectionException('Connection timed out.'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Roster solver is unavailable.');
        (new PrivateSolverClient)->solve((new SolverRequestFactory)->make(Fixtures::snapshot()));
    }
}
