<?php

namespace Tests\Unit;

use App\Services\PrivateSolverClient;
use App\Services\RosterOptimizationService;
use App\Services\SolverRequestFactory;
use App\Services\WholeRosterValidator;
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

        $this->assertSame(1, $first['schema_version']);
        $this->assertSame($first['input_fingerprint'], $second['input_fingerprint']);
        $this->assertSame('Europe/Bucharest', $first['timezone']);
        $this->assertSame([], $first['preserved_assignments']);
    }

    public function test_valid_solver_result_is_independently_validated(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        Http::fake(fn ($request) => Http::response([
            'schema_version' => 1,
            'assignments' => [['place_id' => 'place-1', 'employee_id' => 1]],
            'unfilled_places' => [],
            'status' => 'OPTIMAL',
            'optimality_proven' => true,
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
        Http::fake(fn ($request) => Http::response([
            'schema_version' => 1,
            'assignments' => [['place_id' => 'place-1', 'employee_id' => 99]],
            'unfilled_places' => [],
            'status' => 'OPTIMAL',
            'optimality_proven' => true,
            'context_complete' => true,
            'input_fingerprint' => $request->data()['input_fingerprint'],
            'solver_identity' => 'python3.12.16+ortools9.15.6755',
            'elapsed_ms' => 10,
        ]));

        $this->expectException(RuntimeException::class);
        (new RosterOptimizationService(new SolverRequestFactory, new PrivateSolverClient, new WholeRosterValidator))->optimize(Fixtures::snapshot());
    }

    public function test_malformed_solver_response_is_rejected(): void
    {
        config(['services.roster_solver.url' => 'http://solver:8000']);
        Http::fake(['solver:8000/v1/solve' => Http::response(['schema_version' => 2])]);

        $this->expectException(RuntimeException::class);
        (new PrivateSolverClient)->solve((new SolverRequestFactory)->make(Fixtures::snapshot()));
    }
}
