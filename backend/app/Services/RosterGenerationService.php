<?php

namespace App\Services;

final class RosterGenerationService
{
    public function __construct(
        private readonly RosterSnapshotBuilder $snapshots,
        private readonly RosterOptimizationService $optimization,
    ) {}

    /** @param array<int, array{place_id: int|string, employee_id: int|string}> $preservedAssignments
     *  @param array<string, mixed> $boundaryContext
     *  @return array<string, mixed>
     */
    public function generateMonth(string $month, array $preservedAssignments = [], array $boundaryContext = []): array
    {
        return $this->optimization->optimize($this->snapshots->build($month, $preservedAssignments, $boundaryContext));
    }
}
