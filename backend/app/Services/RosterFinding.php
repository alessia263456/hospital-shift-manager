<?php

namespace App\Services;

final readonly class RosterFinding
{
    /** @param array<string, scalar|null> $details */
    public function __construct(
        public string $code,
        public ?string $occurrenceId = null,
        public ?int $employeeId = null,
        public ?string $placeId = null,
        public array $details = [],
    ) {}
}
