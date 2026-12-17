<?php

namespace App\Http\Controllers;

use App\Models\HospitalClosurePeriod;
use App\Models\ShiftOccurrence;
use App\Services\RosterCutoff;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HospitalClosurePeriodController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $request->validate(['year' => ['required', 'integer', 'between:1900,2200']]);
        $start = sprintf('%04d-01-01', $data['year']);
        $end = sprintf('%04d-12-31', $data['year']);
        $periods = HospitalClosurePeriod::query()->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->orderBy('start_date')->get();

        return response()->json(['data' => $periods->map(fn (HospitalClosurePeriod $period): array => $this->serialize($period))->all()]);
    }

    public function store(Request $request, RosterCutoff $cutoff): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $this->validatedDates($request);
        try {
            $period = DB::transaction(function () use ($data, $request, $cutoff): HospitalClosurePeriod {
                $months = $this->monthsForRanges([[$data['start_date'], $data['end_date']]]);
                $this->lockMonths($months, $cutoff);
                $period = HospitalClosurePeriod::query()->create($data + ['created_by_user_id' => $request->user()->id]);
                $this->invalidateMonths($months, $cutoff);

                return $period;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01') {
                throw ValidationException::withMessages(['start_date' => ['Perioada se suprapune cu o perioadă de închidere existentă.']]);
            }
            throw $exception;
        }

        return response()->json(['data' => $this->serialize($period), 'warnings' => $this->warnings($period)], 201);
    }

    public function update(Request $request, HospitalClosurePeriod $hospitalClosurePeriod, RosterCutoff $cutoff): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $this->validatedDates($request);
        try {
            DB::transaction(function () use ($hospitalClosurePeriod, $data, $cutoff): void {
                $months = $this->monthsForRanges([
                    [$hospitalClosurePeriod->start_date->toDateString(), $hospitalClosurePeriod->end_date->toDateString()],
                    [$data['start_date'], $data['end_date']],
                ]);
                $this->lockMonths($months, $cutoff);
                $period = HospitalClosurePeriod::query()->whereKey($hospitalClosurePeriod->id)->lockForUpdate()->firstOrFail();
                $period->fill($data)->save();
                $this->invalidateMonths($months, $cutoff);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01') {
                throw ValidationException::withMessages(['start_date' => ['Perioada se suprapune cu o perioadă de închidere existentă.']]);
            }
            throw $exception;
        }
        $period = $hospitalClosurePeriod->fresh();

        return response()->json(['data' => $this->serialize($period), 'warnings' => $this->warnings($period)]);
    }

    public function destroy(Request $request, HospitalClosurePeriod $hospitalClosurePeriod, RosterCutoff $cutoff): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        DB::transaction(function () use ($hospitalClosurePeriod, $cutoff): void {
            $months = $this->monthsForRanges([[$hospitalClosurePeriod->start_date->toDateString(), $hospitalClosurePeriod->end_date->toDateString()]]);
            $this->lockMonths($months, $cutoff);
            HospitalClosurePeriod::query()->whereKey($hospitalClosurePeriod->id)->lockForUpdate()->firstOrFail()->delete();
            $this->invalidateMonths($months, $cutoff);
        });

        return response()->json(status: 204);
    }

    private function validatedDates(Request $request): array
    {
        if (array_diff(array_keys($request->all()), ['start_date', 'end_date']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar data de început și data de sfârșit.']]);
        }
        $data = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        return $data;
    }

    private function warnings(HospitalClosurePeriod $period): array
    {
        return ShiftOccurrence::query()->with('definition')->whereBetween('roster_date', [$period->start_date->toDateString(), $period->end_date->toDateString()])
            ->orderBy('roster_date')->get()->map(fn (ShiftOccurrence $occurrence): array => [
                'date' => $occurrence->roster_date->toDateString(),
                'occurrence_id' => $occurrence->id,
                'shift_code' => $occurrence->definition->code,
                'status' => $occurrence->status,
            ])->all();
    }

    private function serialize(HospitalClosurePeriod $period): array
    {
        return ['id' => $period->id, 'start_date' => $period->start_date->toDateString(), 'end_date' => $period->end_date->toDateString()];
    }

    /** @param array<int, array{string, string}> $ranges @return array<int, string> */
    private function monthsForRanges(array $ranges): array
    {
        $months = [];
        foreach ($ranges as [$start, $end]) {
            $date = Carbon::createFromFormat('!Y-m-d', $start, 'Europe/Bucharest')->startOfMonth();
            $last = Carbon::createFromFormat('!Y-m-d', $end, 'Europe/Bucharest')->startOfMonth();
            while ($date->lte($last)) {
                $months[] = $date->format('Y-m');
                $date->addMonth();
            }
        }

        return array_values(array_unique($months));
    }

    /** @param array<int, string> $months */
    private function lockMonths(array $months, RosterCutoff $cutoff): void
    {
        sort($months);
        foreach ($months as $month) {
            $cutoff->lockMonth($month);
            $cutoff->assertUnpublished($month);
        }
    }

    /** @param array<int, string> $months */
    private function invalidateMonths(array $months, RosterCutoff $cutoff): void
    {
        foreach ($months as $month) {
            $cutoff->bumpVersion($month);
            $cutoff->invalidateDraft($month);
        }
    }

    private function authorizeHeadNurse(Request $request): void
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
    }
}
