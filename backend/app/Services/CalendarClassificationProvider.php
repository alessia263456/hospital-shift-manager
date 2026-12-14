<?php

namespace App\Services;

interface CalendarClassificationProvider
{
    /** @return array{day_class: 'weekday'|'weekend_holiday', metadata: array<string, mixed>} */
    public function forDate(string $date): array;
}
