<?php

namespace App\Services;

use App\Models\HospitalClosurePeriod;
use App\Models\LegalHoliday;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class HolidayClosureCalendarClassificationProvider implements CalendarClassificationProvider
{
    public function __construct(private readonly HolidayCalendarService $holidays) {}

    public function forDate(string $date): array
    {
        $localDate = Carbon::createFromFormat('!Y-m-d', $date, 'Europe/Bucharest');
        try {
            $this->holidays->ensureYear((int) $localDate->format('Y'));
        } catch (\RuntimeException $exception) {
            throw new ServiceUnavailableHttpException(null, $exception->getMessage(), $exception);
        }

        $holiday = LegalHoliday::query()->whereDate('holiday_date', $date)->first();
        $closure = HospitalClosurePeriod::query()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)->first();
        $weekday = $localDate->isWeekend();
        $underlyingClass = $holiday || $weekday ? 'weekend_holiday' : 'weekday';
        $classification = $closure ? 'hospital_closure' : ($holiday ? 'public_holiday' : ($weekday ? 'weekend' : 'weekday'));

        return [
            'day_class' => $underlyingClass,
            'metadata' => [
                'classification' => $classification,
                'underlying_day_class' => $underlyingClass,
                'is_public_holiday' => $holiday !== null,
                'public_holiday_name' => $holiday?->name,
                'closure' => $closure ? [
                    'is_closed' => true,
                    'id' => $closure->id,
                    'start_date' => $closure->start_date->toDateString(),
                    'end_date' => $closure->end_date->toDateString(),
                ] : ['is_closed' => false],
                'automatic_generation_allowed' => $closure === null,
            ],
        ];
    }
}
