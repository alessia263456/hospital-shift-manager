<?php

namespace App\Services;

use App\Models\ShiftDefinition;
use App\Models\ShiftOccurrence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AutomaticShiftOccurrenceCreator
{
    public function __construct(
        private readonly CalendarClassificationProvider $calendar,
        private readonly ShiftOccurrenceSynchronizer $synchronizer,
    ) {}

    /** Create only configured, missing occurrences for a month. Returns the number created. */
    public function createMissingForMonth(string $month): int
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new InvalidArgumentException('Month must use YYYY-MM format.');
        }

        $start = Carbon::createFromFormat('!Y-m-d', $month.'-01', 'Europe/Bucharest');
        $end = $start->copy()->endOfMonth();
        $created = 0;
        $definitions = ShiftDefinition::query()->with(['versions' => fn ($query) => $query
            ->whereDate('effective_from', '<=', $end->toDateString())
            ->orderBy('effective_from')->orderBy('version_number')])
            ->whereIn('code', ['weekday_morning', 'weekday_afternoon', 'weekday_night', 'weekend_morning', 'weekend_night'])
            ->orderBy('id')->get();
        $existing = ShiftOccurrence::query()->whereBetween('roster_date', [$start->toDateString(), $end->toDateString()])
            ->get(['roster_date', 'shift_definition_id'])
            ->mapWithKeys(fn (ShiftOccurrence $occurrence): array => [$occurrence->roster_date->toDateString().':'.$occurrence->shift_definition_id => true]);

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $classification = $this->calendar->forDate($date->toDateString());
            if (($classification['metadata']['automatic_generation_allowed'] ?? false) !== true) {
                continue;
            }

            foreach ($definitions as $definition) {
                $version = $definition->versions->filter(fn ($candidate): bool => $candidate->effective_from->toDateString() <= $date->toDateString())
                    ->sortByDesc(fn ($candidate): string => $candidate->effective_from->toDateString().sprintf('%08d', $candidate->version_number))->first();
                if ($version === null || $version->day_class !== $classification['day_class']) {
                    continue;
                }
                $key = $date->toDateString().':'.$definition->id;
                if ($existing->has($key)) {
                    continue;
                }

                try {
                    DB::transaction(function () use ($date, $definition, $version): void {
                        $occurrence = ShiftOccurrence::query()->create([
                            'roster_date' => $date->toDateString(),
                            'shift_definition_id' => $definition->id,
                            'shift_definition_version_id' => $version->id,
                            'status' => 'draft',
                        ]);
                        $this->synchronizer->createPlaces($occurrence->load('version'));
                    });
                    $created++;
                    $existing->put($key, true);
                } catch (QueryException $exception) {
                    if ($exception->getCode() !== '23505') {
                        throw $exception;
                    }
                }
            }
        }

        return $created;
    }
}
