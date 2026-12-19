<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class ScheduledHourAllocator
{
    /** @param array<string, mixed> $assignment @return array<int, array{date: string, month: string, week: string, hours: float}> */
    public function parts(array $assignment): array
    {
        $start = new DateTimeImmutable($assignment['scheduled_start_local'], new DateTimeZone('UTC'));
        $end = new DateTimeImmutable($assignment['scheduled_end_local'], new DateTimeZone('UTC'));
        $wallSeconds = max(1, $end->getTimestamp() - $start->getTimestamp());
        $configuredHours = (float) $assignment['configured_duration_hours'];
        $parts = [];
        $cursor = $start;

        while ($cursor < $end) {
            $midnight = $cursor->setTime(0, 0)->modify('+1 day');
            $segmentEnd = $end < $midnight ? $end : $midnight;
            $hours = $configuredHours * (($segmentEnd->getTimestamp() - $cursor->getTimestamp()) / $wallSeconds);
            $parts[] = [
                'date' => $cursor->format('Y-m-d'),
                'month' => $cursor->format('Y-m'),
                'week' => $cursor->format('o-W'),
                'hours' => $hours,
            ];
            $cursor = $segmentEnd;
        }

        return $parts;
    }

    /** @param array<int, array<string, mixed>> $assignments @return array<int, float> */
    public function monthlyTotals(array $assignments, string $month): array
    {
        $totals = [];
        foreach ($assignments as $assignment) {
            foreach ($this->parts($assignment) as $part) {
                if ($part['month'] !== $month) {
                    continue;
                }
                $employeeId = (int) $assignment['employee_id'];
                $totals[$employeeId] = ($totals[$employeeId] ?? 0.0) + $part['hours'];
            }
        }

        ksort($totals);

        return array_map(fn (float $hours): float => round($hours, 6), $totals);
    }
}
