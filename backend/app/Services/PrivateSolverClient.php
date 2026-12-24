<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class PrivateSolverClient
{
    /** @param array<string, mixed> $request @return array<string, mixed> */
    public function solve(array $request): array
    {
        $baseUrl = rtrim((string) config('services.roster_solver.url'), '/');
        if ($baseUrl === '') {
            throw new RuntimeException('Roster solver is not configured.');
        }

        try {
            $response = Http::acceptJson()->asJson()->connectTimeout(2)->timeout(12)
                ->post($baseUrl.'/v1/solve', $request);
        } catch (\Throwable $exception) {
            throw new RuntimeException('Roster solver is unavailable.', previous: $exception);
        }
        if (! $response->successful()) {
            $error = $response->json('error');
            $detail = is_string($error) ? ': '.mb_substr($error, 0, 200) : '';
            throw new RuntimeException('Roster solver rejected the request (HTTP '.$response->status().')'.$detail.'.');
        }
        $result = $response->json();
        if (! is_array($result) || ($result['schema_version'] ?? null) !== 3
            || ($result['input_fingerprint'] ?? null) !== ($request['input_fingerprint'] ?? null)
            || ! in_array($result['status'] ?? null, ['OPTIMAL', 'FEASIBLE'], true)
            || ! is_bool($result['optimality_proven'] ?? null)
            || (($result['status'] === 'OPTIMAL') !== $result['optimality_proven'])
            || ! is_bool($result['context_complete'] ?? null)
            || ($result['solver_identity'] ?? null) !== 'python3.12.16+ortools9.15.6755'
            || ! is_int($result['elapsed_ms'] ?? null)
            || $result['elapsed_ms'] < 0
            || ! is_array($result['assignments'] ?? null)
            || ! is_array($result['unfilled_places'] ?? null)) {
            throw new RuntimeException('Roster solver returned an invalid response.');
        }
        if (! is_array($result['objective_values'] ?? null)
            || ! is_int($result['objective_values']['filled_places'] ?? null)
            || ! is_int($result['objective_values']['head_nurse_morning_places'] ?? null)
            || ! is_int($result['objective_values']['completed_eligible_premium_patterns'] ?? null)) {
            throw new RuntimeException('Roster solver returned invalid objective values.');
        }
        foreach ($result['assignments'] as $assignment) {
            if (! is_array($assignment) || ! array_key_exists('place_id', $assignment) || ! array_key_exists('employee_id', $assignment)) {
                throw new RuntimeException('Roster solver returned an invalid assignment.');
            }
        }
        foreach ($result['unfilled_places'] as $vacancy) {
            if (! is_array($vacancy) || ! array_key_exists('place_id', $vacancy)
                || ! is_string($vacancy['finding_code'] ?? null) || ! is_string($vacancy['explanation'] ?? null)) {
                throw new RuntimeException('Roster solver returned an invalid vacancy.');
            }
        }

        return $result;
    }
}
