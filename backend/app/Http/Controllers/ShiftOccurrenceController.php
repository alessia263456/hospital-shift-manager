<?php

namespace App\Http\Controllers;

use App\Models\ShiftDefinition;
use App\Models\MonthlyRoster;
use App\Models\ShiftOccurrence;
use App\Services\CalendarClassificationProvider;
use App\Services\RosterCutoff;
use App\Services\ShiftOccurrenceSynchronizer;
use App\Services\ShiftMarketplaceService;
use App\Services\StaffingRole;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShiftOccurrenceController extends Controller
{
    public function __construct(private readonly CalendarClassificationProvider $calendar) {}

    public function index(Request $request, ShiftMarketplaceService $marketplace): JsonResponse
    {
        if ($request->user()?->application_role === 'employee') {
            return $this->employeeIndex($request, $marketplace);
        }
        $this->authorizeHeadNurse($request);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $start = Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $calendar = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $calendar[] = ['date' => $date->toDateString()] + $this->calendar->forDate($date->toDateString())['metadata'];
        }

        $occurrences = ShiftOccurrence::query()->with(['definition', 'version.requirements.professionalRole', 'version.requirements.qualifications', 'places.requirement', 'places.requirement.professionalRole'])
            ->whereBetween('roster_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('roster_date')->orderBy('id')->get();

        return response()->json(['data' => $occurrences->map(fn (ShiftOccurrence $occurrence): array => $this->serialize($occurrence, $this->calendar->forDate($occurrence->roster_date->toDateString())['metadata']))->values()->all(), 'meta' => ['calendar' => $calendar]]);
    }

    private function employeeIndex(Request $request, ShiftMarketplaceService $marketplace): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $marketplace->refreshApprovedInvalidations();
        $start = Carbon::createFromFormat('Y-m-d', $data['month'].'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $roster = MonthlyRoster::query()->whereDate('roster_month', $data['month'].'-01')->where('status', 'published')->first();
        if ($roster === null) {
            $calendar = [];
            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $calendar[] = ['date' => $date->toDateString()] + $this->calendar->forDate($date->toDateString())['metadata'];
            }
            return response()->json(['data' => [], 'meta' => ['calendar' => $calendar]]);
        }
        $assignmentRows = $roster?->assignments()->whereNotNull('employee_id')->with(['employee.user', 'employee.professionalRole'])
            ->get()->groupBy('shift_occurrence_id') ?? collect();
        $occurrences = ShiftOccurrence::query()->with(['definition', 'version'])
            ->where('status', 'published')->whereBetween('roster_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('roster_date')->orderBy('id')->get();
        $calendar = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $calendar[] = ['date' => $date->toDateString()] + $this->calendar->forDate($date->toDateString())['metadata'];
        }

        return response()->json(['data' => $occurrences->map(fn (ShiftOccurrence $occurrence): array => [
            'id' => (int) $occurrence->id,
            'roster_date' => $occurrence->roster_date->toDateString(),
            'shift_code' => $occurrence->definition->code,
            'shift_name' => $occurrence->definition->name,
            'starts_local' => substr((string) $occurrence->version->starts_local, 0, 8),
            'ends_local' => substr((string) $occurrence->version->ends_local, 0, 8),
            'colleagues' => ($assignmentRows->get($occurrence->id) ?? collect())->map(fn ($assignment): array => [
                'employee_id' => (int) $assignment->employee_id,
                'place_id' => (string) $assignment->place_key,
                'name' => $assignment->employee?->user?->name,
                'professional_role' => $assignment->employee?->professionalRole?->name,
            ])->values()->all(),
        ])->values()->all(), 'meta' => ['calendar' => $calendar]]);
    }

    public function store(Request $request, ShiftOccurrenceSynchronizer $synchronizer, RosterCutoff $cutoff): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        if (array_diff(array_keys($request->all()), ['date', 'shift_code']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar data și codul fix al turei.']]);
        }
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'shift_code' => ['required', 'string', Rule::in(['weekday_morning', 'weekday_afternoon', 'weekday_night', 'weekend_morning', 'weekend_night'])],
        ]);
        abort_unless($cutoff->isOpen(substr($data['date'], 0, 7)), 409, 'Perioada de modificare a graficului s-a încheiat.');
        $classified = $this->calendar->forDate($data['date']);
        $expectedClass = str_starts_with($data['shift_code'], 'weekend_') ? 'weekend_holiday' : 'weekday';
        if ($classified['day_class'] !== $expectedClass) {
            throw ValidationException::withMessages(['shift_code' => ['Tipul turei nu corespunde tipului zilei.']]);
        }

        $definition = ShiftDefinition::query()->where('code', $data['shift_code'])->firstOrFail();
        $version = $definition->versions()->whereDate('effective_from', '<=', $data['date'])->orderByDesc('effective_from')->orderByDesc('version_number')->firstOrFail();
        try {
            $occurrence = DB::transaction(function () use ($data, $definition, $version, $synchronizer, $cutoff): ShiftOccurrence {
                $cutoff->lockMonth(substr($data['date'], 0, 7));
                $cutoff->assertUnpublished(substr($data['date'], 0, 7));
                $occurrence = ShiftOccurrence::query()->create([
                    'roster_date' => $data['date'],
                    'shift_definition_id' => $definition->id,
                    'shift_definition_version_id' => $version->id,
                    'status' => 'draft',
                ]);
                $synchronizer->createPlaces($occurrence->load('version'));
                $cutoff->bumpVersion(substr($data['date'], 0, 7));
                $cutoff->invalidateDraft(substr($data['date'], 0, 7));

                return $occurrence;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                return response()->json(['message' => 'Există deja o tură pentru acest tip și această dată.'], 409);
            }
            throw $exception;
        }

        return response()->json(['data' => $this->serialize($occurrence->load(['definition', 'version.requirements.professionalRole', 'version.requirements.qualifications', 'places.requirement', 'places.requirement.professionalRole']), $classified['metadata'])], 201);
    }

    public function update(Request $request, ShiftOccurrence $shift, ShiftOccurrenceSynchronizer $synchronizer, RosterCutoff $cutoff): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        if (array_diff(array_keys($request->all()), ['date', 'shift_code']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar data și codul fix al turei.']]);
        }
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'shift_code' => ['required', 'string', Rule::in(['weekday_morning', 'weekday_afternoon', 'weekday_night', 'weekend_morning', 'weekend_night'])],
        ]);
        abort_unless($cutoff->isOpen($shift->roster_date->format('Y-m')) && $cutoff->isOpen(substr($data['date'], 0, 7)), 409, 'Perioada de modificare a graficului s-a încheiat.');
        if ($shift->status === 'published') {
            return response()->json(['message' => 'Turele publicate nu pot fi modificate.'], 409);
        }
        $classified = $this->calendar->forDate($data['date']);
        $expectedClass = str_starts_with($data['shift_code'], 'weekend_') ? 'weekend_holiday' : 'weekday';
        if ($classified['day_class'] !== $expectedClass) {
            throw ValidationException::withMessages(['shift_code' => ['Tipul turei nu corespunde tipului zilei.']]);
        }
        $definition = ShiftDefinition::query()->where('code', $data['shift_code'])->firstOrFail();
        $version = $definition->versions()->whereDate('effective_from', '<=', $data['date'])->orderByDesc('effective_from')->orderByDesc('version_number')->firstOrFail();
        try {
            DB::transaction(function () use ($shift, $data, $definition, $version, $synchronizer, $cutoff): void {
                $sourceMonth = $shift->roster_date->format('Y-m');
                $targetMonth = substr($data['date'], 0, 7);
                foreach (collect([$sourceMonth, $targetMonth])->unique()->sort()->values() as $month) {
                    $cutoff->lockMonth($month);
                }
                $cutoff->assertUnpublished($sourceMonth);
                $cutoff->assertUnpublished($targetMonth);
                $locked = ShiftOccurrence::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'published') {
                    abort(409);
                }
                $locked->fill(['roster_date' => $data['date'], 'shift_definition_id' => $definition->id, 'shift_definition_version_id' => $version->id])->save();
                $locked->places()->delete();
                $synchronizer->createPlaces($locked->load('version'));
                $cutoff->bumpVersion($sourceMonth);
                $cutoff->invalidateDraft($sourceMonth);
                if ($targetMonth !== $sourceMonth) {
                    $cutoff->bumpVersion($targetMonth);
                    $cutoff->invalidateDraft($targetMonth);
                }
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                return response()->json(['message' => 'Există deja o tură pentru acest tip și această dată.'], 409);
            }
            throw $exception;
        }

        return response()->json(['data' => $this->serialize($shift->fresh()->load(['definition', 'version.requirements.professionalRole', 'version.requirements.qualifications', 'places.requirement', 'places.requirement.professionalRole']), $classified['metadata'])]);
    }

    private function serialize(ShiftOccurrence $occurrence, array $calendar): array
    {
        $date = $occurrence->roster_date->toDateString();
        $version = $occurrence->version;

        return [
            'id' => $occurrence->id,
            'roster_date' => $date,
            'end_date' => $version->ends_next_day ? Carbon::parse($date)->addDay()->toDateString() : $date,
            'shift_code' => $occurrence->definition->code,
            'status' => $occurrence->status,
            'version_id' => $version->id,
            'starts_local' => substr((string) $version->starts_local, 0, 8),
            'ends_local' => substr((string) $version->ends_local, 0, 8),
            'staffing_requirements' => $version->requirements->map(fn ($requirement): array => [
                'id' => $requirement->id,
                'role_code' => $requirement->professionalRole->code,
                'role_name' => StaffingRole::label($requirement->professionalRole->code, $requirement->professionalRole->name),
                'eligible_role_codes' => StaffingRole::eligibleCodes($requirement->professionalRole->code, $occurrence->definition->code),
                'designated_role_code' => StaffingRole::substituteQualification($requirement->professionalRole->code) === null ? null : $requirement->professionalRole->code,
                'substitute_role_code' => StaffingRole::substituteRoleCode($requirement->professionalRole->code),
                'substitute_qualification_code' => StaffingRole::substituteQualification($requirement->professionalRole->code),
                'required_count' => (int) $requirement->required_count,
                'qualification_codes' => $requirement->qualifications->pluck('code')->all(),
                'places' => $occurrence->places->where('shift_staffing_requirement_id', $requirement->id)->map(fn ($place): array => [
                    'id' => $place->id,
                    'number' => (int) $place->place_number,
                    'status' => 'vacant',
                    'assignee' => null,
                ])->values()->all(),
            ])->values()->all(),
            'calendar' => $calendar,
        ];
    }

    private function authorizeHeadNurse(Request $request): void
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
    }
}
