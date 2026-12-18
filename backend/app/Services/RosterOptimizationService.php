<?php

namespace App\Services;

use RuntimeException;

final class RosterOptimizationService
{
    public function __construct(
        private readonly SolverRequestFactory $requests,
        private readonly PrivateSolverClient $client,
        private readonly WholeRosterValidator $validator,
    ) {}

    /** @param array<string, mixed> $snapshot @return array<string, mixed> */
    public function optimize(array $snapshot): array
    {
        $request = $this->requests->make($snapshot);
        $response = $this->client->solve($request);
        $contextComplete = ($snapshot['boundary_context']['before']['state'] ?? 'unavailable') === 'complete'
            && ($snapshot['boundary_context']['after']['state'] ?? 'unavailable') === 'complete';
        if ($response['context_complete'] !== $contextComplete) {
            throw new RuntimeException('Roster solver boundary-context status does not match the request.');
        }
        $resultSnapshot = $snapshot;
        $employees = array_fill_keys(array_map(fn (array $employee): string => (string) $employee['employee_id'], $snapshot['employees']), true);
        $activePlaces = [];
        foreach ($snapshot['occurrences'] as $occurrence) {
            foreach ($occurrence['staffing_places'] as $place) {
                if (empty($place['replaced_by_place_id'])) {
                    $activePlaces[(string) $place['place_id']] = true;
                }
            }
        }
        $assignments = [];
        foreach ($response['assignments'] as $assignment) {
            if (! isset($assignment['place_id'], $assignment['employee_id'])) {
                throw new RuntimeException('Roster solver returned a malformed assignment.');
            }
            $placeId = (string) $assignment['place_id'];
            if (! isset($activePlaces[$placeId]) || ! isset($employees[(string) $assignment['employee_id']]) || isset($assignments[$placeId])) {
                throw new RuntimeException('Roster solver assigned a place more than once.');
            }
            $assignments[$placeId] = $assignment['employee_id'];
        }
        foreach ($request['preserved_assignments'] as $locked) {
            if (($assignments[(string) $locked['place_id']] ?? null) !== $locked['employee_id']) {
                throw new RuntimeException('Roster solver did not preserve a locked assignment.');
            }
        }
        foreach ($resultSnapshot['occurrences'] as &$occurrence) {
            foreach ($occurrence['staffing_places'] as &$place) {
                if (! empty($place['replaced_by_place_id'])) {
                    continue;
                }
                $place['assigned_employee_id'] = $assignments[(string) $place['place_id']] ?? null;
            }
            unset($place);
        }
        unset($occurrence);
        $validation = $this->validator->validate($resultSnapshot);
        if (! $validation->isValid() || $validation->warnings !== []) {
            throw new RuntimeException('Roster solver result failed strict independent whole-roster validation.');
        }
        $expectedUnfilled = [];
        foreach ($validation->shortages as $finding) {
            $expectedUnfilled[(string) $finding->placeId] = $finding->code;
        }
        $reportedUnfilled = [];
        foreach ($response['unfilled_places'] as $finding) {
            $placeId = (string) $finding['place_id'];
            if (isset($reportedUnfilled[$placeId])) {
                throw new RuntimeException('Roster solver returned a duplicate vacancy.');
            }
            $reportedUnfilled[$placeId] = $finding['finding_code'];
        }
        ksort($expectedUnfilled);
        ksort($reportedUnfilled);
        if ($expectedUnfilled !== $reportedUnfilled) {
            throw new RuntimeException('Roster solver vacancy list does not match independent validation.');
        }

        return ['snapshot' => $resultSnapshot, 'solver' => $response, 'validation' => $validation];
    }
}
