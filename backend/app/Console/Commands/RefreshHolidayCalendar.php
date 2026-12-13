<?php

namespace App\Console\Commands;

use App\Services\HolidayCalendarService;
use Illuminate\Console\Command;
use RuntimeException;

class RefreshHolidayCalendar extends Command
{
    protected $signature = 'calendar:refresh-holidays {year : Calendar year to refresh}';

    protected $description = 'Refresh the cached Romanian national public holidays for a year';

    public function handle(HolidayCalendarService $calendar): int
    {
        $year = filter_var($this->argument('year'), FILTER_VALIDATE_INT);
        if ($year === false || $year < 1900 || $year > 2200) {
            $this->error('Provide a year between 1900 and 2200.');

            return self::FAILURE;
        }

        try {
            $calendar->refreshYear($year, false);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Holiday calendar refreshed for {$year}.");

        return self::SUCCESS;
    }
}
