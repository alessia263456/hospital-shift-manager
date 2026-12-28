<?php

namespace App\Http\Controllers;

use App\Models\RosterInput;
use App\Services\PayrollReportService;
use App\Services\RosterCutoff;
use App\Services\RosterLifecycleService;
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

    public function replace(Request $request, RosterCutoff $cutoff, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $query = $request->query();
        $monthData = validator($query, ['month' => ['required', 'date_format:Y-m']])->validate();
        abort_unless($cutoff->isOpen($monthData['month']), 409, 'Perioada de modificare a graficului s-a încheiat.');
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
        $rosters->assertPlanningMarkEntriesCompatible($data['entries']);

        DB::transaction(function () use ($data, $start, $end, $monthData, $cutoff, $request): void {
            app(PayrollReportService::class)->assertSourcesWritable($monthData['month']);
            $cutoff->lockMonth($monthData['month']);
            $cutoff->assertUnpublished($monthData['month']);
            $roster = DB::table('monthly_rosters')->whereDate('roster_month', $monthData['month'].'-01')->lockForUpdate()->first();
            $beforeAssignments = $roster === null ? [] : DB::table('roster_assignments')->where('monthly_roster_id', $roster->id)->get()->map(fn ($row): array => ['occurrence_id' => (int) $row->shift_occurrence_id, 'place_key' => $row->place_key, 'employee_id' => $row->employee_id === null ? null : (int) $row->employee_id, 'source' => $row->source, 'source_label' => $row->source_label ?? null, 'is_overage' => (bool) ($row->is_overage ?? false), 'overage_requirement_id' => $row->overage_requirement_id ?? null])->all();
            $beforeInputs = DB::table('roster_inputs')->whereBetween('roster_date', [$start, $end])->get()->map(fn ($row): array => ['employee_id' => (int) $row->employee_id, 'date' => $row->roster_date, 'mark' => $row->mark])->all();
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
            if ($roster !== null && $roster->status === 'draft') {
                foreach ($data['entries'] as $entry) {
                    if (! in_array($entry['mark'], ['C', 'L', 'E'], true)) {
                        continue;
                    }
                    foreach (DB::table('roster_assignments as a')->join('shift_occurrences as o', 'o.id', '=', 'a.shift_occurrence_id')->join('shift_definition_versions as v', 'v.id', '=', 'o.shift_definition_version_id')->where('a.monthly_roster_id', $roster->id)->where('a.employee_id', $entry['employee_id'])->whereDate('o.roster_date', $entry['date'])->select('a.*', 'o.roster_date', 'v.starts_local')->get() as $assignment) {
                        $startsAt = Carbon::createFromFormat('!Y-m-d H:i:s', $assignment->roster_date.' '.substr((string) $assignment->starts_local, 0, 8), 'Europe/Bucharest');
                        abort_if($startsAt->lte(Carbon::now('Europe/Bucharest')), 409, 'Tura a început și marcajul nu poate elimina atribuirea.');
                        DB::table('roster_assignment_history')->insert(['monthly_roster_id' => $roster->id, 'shift_occurrence_id' => $assignment->shift_occurrence_id, 'place_key' => $assignment->place_key, 'previous_employee_id' => $assignment->employee_id, 'current_employee_id' => null, 'changed_by_user_id' => $request->user()->id, 'source' => 'manual', 'reason' => 'Marcaj de disponibilitate aplicat', 'created_at' => now()]);
                        if (($assignment->is_overage ?? false)) {
                            DB::table('roster_assignments')->where('id', $assignment->id)->delete();
                        } else {
                            DB::table('roster_assignments')->where('id', $assignment->id)->update(['employee_id' => null, 'source' => 'generated', 'updated_at' => now()]);
                        }
                    }
                }
            }
            if ($roster !== null && $roster->status === 'draft') {
                $afterAssignments = DB::table('roster_assignments')->where('monthly_roster_id', $roster->id)->get()->map(fn ($row): array => ['occurrence_id' => (int) $row->shift_occurrence_id, 'place_key' => $row->place_key, 'employee_id' => $row->employee_id === null ? null : (int) $row->employee_id, 'source' => $row->source, 'source_label' => $row->source_label ?? null, 'is_overage' => (bool) ($row->is_overage ?? false), 'overage_requirement_id' => $row->overage_requirement_id ?? null])->all();
                $afterInputs = array_map(fn (array $row): array => ['employee_id' => $row['employee_id'], 'date' => $row['date'], 'mark' => $row['mark']], $data['entries']);
                DB::table('roster_manual_actions')->insert(['monthly_roster_id' => $roster->id, 'revision_id' => null, 'actor_id' => $request->user()->id, 'before_state' => json_encode(['assignments' => $beforeAssignments, 'inputs' => $beforeInputs], JSON_THROW_ON_ERROR), 'after_state' => json_encode(['assignments' => $afterAssignments, 'inputs' => $afterInputs], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('monthly_rosters')->where('id', $roster->id)->update(['is_stale' => false, 'version' => DB::raw('version + 1'), 'updated_at' => now()]);
            }
            $cutoff->bumpVersion($monthData['month']);
        });
        $rosters->revalidateInputs($monthData['month'], $request->user());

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
