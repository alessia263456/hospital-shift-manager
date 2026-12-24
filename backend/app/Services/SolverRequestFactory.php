<?php

namespace App\Services;

use InvalidArgumentException;

final class SolverRequestFactory
{
    /** @param array<string, mixed> $snapshot @return array<string, mixed> */
    public function make(array $snapshot, array $configuration = []): array
    {
        foreach (['target_month', 'timezone', 'employees', 'occurrences', 'calendar', 'boundary_context'] as $required) {
            if (! array_key_exists($required, $snapshot)) {
                throw new InvalidArgumentException("Roster snapshot is missing {$required}.");
            }
        }
        if ($snapshot['timezone'] !== 'Europe/Bucharest') {
            throw new InvalidArgumentException('Roster snapshot timezone must be Europe/Bucharest.');
        }

        $canonical = $this->sortRecursively($snapshot);
        $canonical['employees'] = $this->ordered($canonical['employees'], ['employee_id']);
        $canonical['occurrences'] = $this->ordered($canonical['occurrences'], ['roster_date', 'occurrence_id']);
        foreach ($canonical['occurrences'] as &$occurrence) {
            $occurrence['staffing_requirements'] = $this->ordered($occurrence['staffing_requirements'], ['requirement_id']);
            $occurrence['staffing_places'] = $this->ordered($occurrence['staffing_places'], ['place_id']);
        }
        unset($occurrence);
        $canonical['calendar'] = $this->ordered($canonical['calendar'], ['local_date']);
        $canonical['schema_version'] = 5;
        $canonical['configuration'] = $this->sortRecursively($configuration + ['max_time_seconds' => 10, 'random_seed' => 0]);
        $canonical['preserved_assignments'] = $this->ordered($canonical['preserved_assignments'] ?? [], ['place_id']);
        $canonical['rules'] = [
            'timezone' => 'Europe/Bucharest',
            'hard_planning_marks' => ['C', 'L', 'E'],
            'soft_preference_periods' => ['PD' => 'morning', 'PA' => 'afternoon', 'PN' => 'night'],
            'max_shifts_per_roster_date' => 1,
            'rest_after_8_hour_start_gap_hours' => 24,
            'rest_after_12_hour_end_gap_hours' => 24,
            'maximum_consecutive_workdays' => 5,
            'rest_after_five_consecutive_days_hours' => 48,
            'weekly_scheduled_hours_cap' => 48,
            'monthly_scheduled_hours_per_workday' => 8,
            'monthly_night_assignment_cap' => 5,
            'maximum_consecutive_night_assignments' => 3,
            'premium_pattern' => ['ordinary' => [5, 5, 5], 'after_five_concediu' => [4, 4, 4], 'afternoon_hours_per_shift' => 8],
            'objective_order' => ['head_nurse_morning_places', 'completed_eligible_premium_patterns', 'filled_places', 'preferences'],
        ];
        $canonical['input_fingerprint'] = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $canonical;
    }

    private function ordered(array $items, array $keys): array
    {
        usort($items, function (array $a, array $b) use ($keys): int {
            foreach ($keys as $key) {
                $comparison = (string) ($a[$key] ?? '') <=> (string) ($b[$key] ?? '');
                if ($comparison !== 0) {
                    return $comparison;
                }
            }

            return 0;
        });

        return $items;
    }

    private function sortRecursively(array $value): array
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->sortRecursively($item);
            }
        }
        unset($item);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
