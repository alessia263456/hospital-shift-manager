<?php

namespace App\Services;

final readonly class RosterValidationResult
{
    /**
     * @param  array<int, RosterFinding>  $hardViolations
     * @param  array<int, RosterFinding>  $warnings
     * @param  array<int, RosterFinding>  $shortages
     * @param  array<int, RosterFinding>  $preferences
     * @param  array<int, RosterFinding>  $contextFindings
     * @param  array<int, float>  $monthlyScheduledHours
     */
    public function __construct(
        public array $hardViolations,
        public array $warnings,
        public array $shortages,
        public array $preferences,
        public bool $contextComplete,
        public array $contextFindings,
        public array $monthlyScheduledHours = [],
    ) {}

    public function isValid(): bool
    {
        return $this->hardViolations === [];
    }
}
