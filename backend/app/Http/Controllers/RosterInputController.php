<?php

namespace App\Http\Controllers;

use App\Models\RosterInput;
use App\Services\RosterCutoff;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RosterInputController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        [$start, $end] = $this->monthBounds($data['month']);
        $inputs = RosterInput::query()->whereBetween('roster_date', [$start, $end])
            ->orderBy('roster_date')->orderBy('employee_id')->get();

        return response()->json(['data' => $inputs->map(fn (RosterInput $input): array => $this->serialize($input))->values()->all()]);
    }

    public function replace(Request $request, RosterCutoff $cutoff): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $query = $request->query();
        $monthData = validator($query, ['month' => ['required', 'date_format:Y-m']])->validate();
        abort_unless($cutoff->isOpen($monthData['month']), 409, 'Perioada de modificare a registrului s-a încheiat.');
        [$start, $end] = $this->monthBounds($monthData['month']);

        if (array_diff(array_keys($request->json()->all()), ['entries']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar intrările lunii selectate.']]);
        }

        $data = $request->validate([
            'entries' => ['present', 'array'],
            'entries.*' => ['required', 'array:employee_id,date,mark'],
            'entries.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'entries.*.date' => ['required', 'date_format:Y-m-d'],
            'entries.*.mark' => ['required', 'string', Rule::in(['C', 'L', 'E', 'PD', 'PA', 'PN'])],
        ]);

        $seen = [];
        foreach ($data['entries'] as $index => $entry) {
            if ($entry['date'] < $start || $entry['date'] > $end) {
                throw ValidationException::withMessages(["entries.{$index}.date" => ['Data trebuie să fie în luna selectată.']]);
            }
            $key = $entry['employee_id'].':'.$entry['date'];
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(["entries.{$index}.date" => ['Există mai multe marcaje pentru același angajat și aceeași dată.']]);
            }
            $seen[$key] = true;
        }

        DB::transaction(function () use ($data, $start, $end, $monthData, $cutoff): void {
            $cutoff->lockMonth($monthData['month']);
            $cutoff->assertUnpublished($monthData['month']);
            RosterInput::query()->whereBetween('roster_date', [$start, $end])->delete();
            if ($data['entries'] !== []) {
                $timestamp = now();
                RosterInput::query()->insert(array_map(fn (array $entry): array => [
                    'employee_id' => $entry['employee_id'],
                    'roster_date' => $entry['date'],
                    'mark' => $entry['mark'],
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ], $data['entries']));
            }
            $cutoff->bumpVersion($monthData['month']);
            $cutoff->invalidateDraft($monthData['month']);
        });

        $inputs = RosterInput::query()->whereBetween('roster_date', [$start, $end])
            ->orderBy('roster_date')->orderBy('employee_id')->get();

        return response()->json(['data' => $inputs->map(fn (RosterInput $input): array => $this->serialize($input))->values()->all()]);
    }

    /** @return array{string, string} */
    private function monthBounds(string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth()->toDateString();

        return [$start, Carbon::parse($start)->endOfMonth()->toDateString()];
    }

    /** @return array{employee_id: int, date: string, mark: string} */
    private function serialize(RosterInput $input): array
    {
        return ['employee_id' => (int) $input->employee_id, 'date' => $input->roster_date->toDateString(), 'mark' => $input->mark];
    }

    private function authorizeHeadNurse(Request $request): void
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
    }
}
