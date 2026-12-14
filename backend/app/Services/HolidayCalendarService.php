<?php

namespace App\Services;

use App\Models\HolidayCalendarYear;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class HolidayCalendarService
{
    private const ROMANIAN_NAMES = [
        "New Year's Day" => 'Anul Nou',
        "Day after New Year's Day" => 'A doua zi de Anul Nou',
        'Epiphany' => 'Bobotează',
        'Saint John the Baptist' => 'Sfântul Ion',
        'Union Day/Small Union' => 'Unirea Principatelor Române',
        'Good Friday' => 'Vinerea Mare',
        'Labour Day' => 'Ziua Muncii',
        "Children's Day" => 'Ziua Copilului',
        'Easter Sunday' => 'Paștele',
        'Easter Monday' => 'A doua zi de Paște',
        'Pentecost' => 'Rusaliile',
        'Whit Monday' => 'A doua zi de Rusalii',
        'Dormition of the Theotokos' => 'Adormirea Maicii Domnului',
        "St. Andrew's Day" => 'Sfântul Andrei',
        'National Day/Great Union' => 'Ziua Națională a României',
        'Christmas Day' => 'Crăciunul',
        "St. Stephen's Day" => 'A doua zi de Crăciun',
    ];

    public function ensureYear(int $year): void
    {
        if (HolidayCalendarYear::query()->whereKey($year)->exists()) {
            return;
        }

        $this->refreshYear($year);
    }

    public function refreshYear(int $year, bool $preserveOnFailure = true): void
    {
        try {
            $response = Http::acceptJson()->timeout(10)->get("https://nagerholidays.com/api/v4/Holidays/RO/{$year}");
            if (! $response->successful() || ! is_array($response->json())) {
                throw new RuntimeException('The holiday provider returned an invalid response.');
            }
            $records = $response->json();
            foreach ($records as $record) {
                if (! $this->validRecord($record, $year)) {
                    throw new RuntimeException('The holiday provider returned an invalid record.');
                }
            }
        } catch (ConnectionException|RuntimeException $exception) {
            if ($preserveOnFailure && HolidayCalendarYear::query()->whereKey($year)->exists()) {
                return;
            }

            throw new RuntimeException('Holiday data is unavailable for '.$year.'.', previous: $exception);
        }

        $holidays = collect($records)
            ->filter(fn (array $record): bool => $record['countryCode'] === 'RO' && $record['nationalHoliday'] === true && in_array('Public', $record['holidayTypes'], true))
            ->groupBy('date')
            ->map(function ($recordsForDate, string $date) use ($year): array {
                $names = $recordsForDate->pluck('name')->unique()->values();

                return [
                    'holiday_date' => $date,
                    'year' => $year,
                    'name' => $names->map(fn (string $name): string => self::ROMANIAN_NAMES[$name] ?? $name)->implode(' / '),
                    'provider_name' => $names->implode(' / '),
                ];
            })->values()->all();

        DB::transaction(function () use ($year, $holidays): void {
            HolidayCalendarYear::query()->updateOrCreate(['year' => $year], ['refreshed_at' => now()]);
            DB::table('legal_holidays')->where('year', $year)->delete();
            foreach (array_chunk($holidays, 500) as $chunk) {
                DB::table('legal_holidays')->insert($chunk);
            }
        });
    }

    private function validRecord(mixed $record, int $year): bool
    {
        if (! is_array($record)
            || ! isset($record['date'], $record['name'], $record['countryCode'], $record['nationalHoliday'], $record['holidayTypes'])
            || ! is_string($record['date'])
            || ! is_string($record['name'])
            || trim($record['name']) === ''
            || ! is_string($record['countryCode'])
            || ! is_bool($record['nationalHoliday'])
            || ! is_array($record['holidayTypes'])) {
            return false;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $record['date'], 'Europe/Bucharest');
        } catch (\Throwable) {
            return false;
        }

        return $date !== false && $date->format('Y-m-d') === $record['date'] && (int) $date->format('Y') === $year
            && collect($record['holidayTypes'])->every(fn (mixed $type): bool => is_string($type));
    }
}
