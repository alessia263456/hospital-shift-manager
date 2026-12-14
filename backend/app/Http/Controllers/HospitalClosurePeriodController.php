<?php

namespace App\Http\Controllers;

use App\Models\HospitalClosurePeriod;
use App\Models\ShiftOccurrence;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

    public function store(Request $request): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $this->validatedDates($request);
        try {
            $period = HospitalClosurePeriod::query()->create($data + ['created_by_user_id' => $request->user()->id]);
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01') {
                throw ValidationException::withMessages(['start_date' => ['Perioada se suprapune cu o perioadă de închidere existentă.']]);
            }
            throw $exception;
        }

        return response()->json(['data' => $this->serialize($period), 'warnings' => $this->warnings($period)], 201);
    }

    public function update(Request $request, HospitalClosurePeriod $hospitalClosurePeriod): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $this->validatedDates($request);
        try {
            DB::transaction(function () use ($hospitalClosurePeriod, $data): void {
                $period = HospitalClosurePeriod::query()->whereKey($hospitalClosurePeriod->id)->lockForUpdate()->firstOrFail();
                $period->fill($data)->save();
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

    public function destroy(Request $request, HospitalClosurePeriod $hospitalClosurePeriod): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $hospitalClosurePeriod->delete();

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

    private function authorizeHeadNurse(Request $request): void
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
    }
}
