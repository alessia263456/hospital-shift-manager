<?php

namespace App\Http\Controllers;

use App\Services\RosterLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RosterLifecycleController extends Controller
{
    public function show(Request $request, RosterLifecycleService $rosters): JsonResponse
    {
        abort_unless(in_array($request->user()?->application_role, ['employee', 'head_nurse', 'head_doctor'], true), 403);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $user = $request->user();
        $employeeId = $user->employee?->id;
        $roster = match ($user->application_role) {
            'employee' => $rosters->readPublishedForEmployee($data['month'], $employeeId === null ? null : (int) $employeeId),
            'head_doctor' => $rosters->readPublishedForDepartment($data['month']),
            default => $rosters->read($data['month']),
        };
        if ($user->application_role === 'head_nurse') {
            $roster['personal_marks'] = $rosters->publishedPersonalMarks($data['month'], $employeeId === null ? null : (int) $employeeId);
        }

        return response()->json(['data' => $roster]);
    }

    public function generate(Request $request, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        if (array_diff(array_keys($request->all()), ['month']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar luna graficului.']]);
        }
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        try {
            return response()->json(['data' => $rosters->generate($data['month'], $request->user())]);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'Generarea graficului nu este disponibilă momentan.'], 503);
        }
    }

    public function savePreparation(Request $request, string $month, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        if (array_diff(array_keys($request->all()), ['entries', 'manual_assignments']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar marcajele și turele manuale ale lunii.']]);
        }
        $data = $request->validate([
            'entries' => ['present', 'array'],
            'entries.*' => ['required', 'array:employee_id,date,mark'],
            'entries.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'entries.*.date' => ['required', 'date_format:Y-m-d'],
            'entries.*.mark' => ['required', 'string', Rule::in(['C', 'L', 'E', 'PD', 'PA', 'PN'])],
            // An empty array is the normal case when preparation contains no
            // manually assigned shifts. Laravel's `required` rejects it.
            'manual_assignments' => ['present', 'array'],
            'manual_assignments.*' => ['required', 'array:occurrence_id,employee_id,confirm_availability'],
            'manual_assignments.*.occurrence_id' => ['required', 'integer', 'exists:shift_occurrences,id'],
            'manual_assignments.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'manual_assignments.*.confirm_availability' => ['sometimes', 'boolean'],
        ]);
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();
        foreach ($data['entries'] as $index => $entry) {
            if ($entry['date'] < $start || $entry['date'] > $end) {
                throw ValidationException::withMessages(["entries.{$index}.date" => ['Data trebuie să fie în luna selectată.']]);
            }
        }

        return response()->json(['data' => $rosters->savePreparation($month, $data['entries'], $data['manual_assignments'], $request->user())]);
    }

    public function correct(Request $request, string $month, string $place, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        if (array_diff(array_keys($request->all()), ['employee_id', 'confirm_availability']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar angajatul propus și confirmarea disponibilității.']]);
        }
        $data = $request->validate([
            'employee_id' => ['present', 'nullable', 'integer', 'exists:employees,id'],
            'confirm_availability' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['data' => $rosters->correct($month, $place, $data['employee_id'], $request->user(), (bool) ($data['confirm_availability'] ?? false))]);
    }

    public function assignDirect(Request $request, string $month, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        if (array_diff(array_keys($request->all()), ['occurrence_id', 'employee_id', 'remove_employee_id', 'confirm_availability']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar tura, angajatul și confirmarea disponibilității.']]);
        }
        $data = $request->validate([
            'occurrence_id' => ['required', 'integer', 'exists:shift_occurrences,id'],
            'employee_id' => ['present', 'nullable', 'integer', 'exists:employees,id'],
            'remove_employee_id' => ['sometimes', 'integer', 'exists:employees,id'],
            'confirm_availability' => ['sometimes', 'boolean'],
        ]);

        return response()->json(['data' => $rosters->assignDirect($month, $data['occurrence_id'], $data['employee_id'], $request->user(), (bool) ($data['confirm_availability'] ?? false), $data['remove_employee_id'] ?? null)]);
    }

    public function undo(Request $request, string $month, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        if ($request->all() !== []) {
            throw ValidationException::withMessages(['request' => ['Anularea nu acceptă date suplimentare.']]);
        }

        return response()->json(['data' => $rosters->undo($month, $request->user())]);
    }

    public function openRevision(Request $request, string $month, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);

        return response()->json(['data' => $rosters->openRevision($this->validateMonth($month), $request->user())]);
    }

    public function showRevision(Request $request, string $month, int $revision, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);

        return response()->json(['data' => $rosters->readRevision($this->validateMonth($month), $revision)]);
    }

    public function assignRevision(Request $request, string $month, int $revision, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        $data = $request->validate(['occurrence_id' => ['required', 'integer', 'exists:shift_occurrences,id'], 'employee_id' => ['present', 'nullable', 'integer', 'exists:employees,id'], 'remove_employee_id' => ['sometimes', 'integer', 'exists:employees,id'], 'confirm_availability' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $rosters->assignRevision($month, $revision, $data['occurrence_id'], $data['employee_id'], (bool) ($data['confirm_availability'] ?? false), $data['remove_employee_id'] ?? null)]);
    }

    public function undoRevision(Request $request, string $month, int $revision, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);

        return response()->json(['data' => $rosters->undoRevision($this->validateMonth($month), $revision)]);
    }

    public function saveRevisionInputs(Request $request, string $month, int $revision, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        $data = $request->validate([
            'entries' => ['present', 'array'],
            'entries.*' => ['required', 'array:employee_id,date,mark'],
            'entries.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'entries.*.date' => ['required', 'date_format:Y-m-d'],
            'entries.*.mark' => ['required', 'string', Rule::in(['C', 'L', 'E', 'PD', 'PA', 'PN'])],
        ]);
        $start = $month.'-01';
        $end = Carbon::parse($start)->endOfMonth()->toDateString();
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

        return response()->json(['data' => $rosters->saveRevisionInputs($month, $revision, $data['entries'], $request->user())]);
    }

    public function discardRevision(Request $request, string $month, int $revision, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $rosters->discardRevision($this->validateMonth($month), $revision);

        return response()->json(['data' => ['discarded' => true]]);
    }

    public function republishRevision(Request $request, string $month, int $revision, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        $data = $request->validate(['confirmed_vacancies_fingerprint' => ['required', 'string', 'size:64'], 'confirmed_warnings_fingerprint' => ['required', 'string', 'size:64']]);

        return response()->json(['data' => $rosters->republishRevision($month, $revision, $data['confirmed_vacancies_fingerprint'], $data['confirmed_warnings_fingerprint'], $request->user())]);
    }

    public function clearGenerated(Request $request, string $month, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        if ($request->all() !== []) {
            throw ValidationException::withMessages(['request' => ['Ștergerea nu acceptă date suplimentare.']]);
        }

        return response()->json(['data' => $rosters->clearGenerated($month, $request->user())]);
    }

    public function publish(Request $request, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'confirmed_vacancies_fingerprint' => ['required', 'string', 'size:64'],
            'confirmed_warnings_fingerprint' => ['required', 'string', 'size:64'],
        ]);

        return response()->json(['data' => $rosters->publish($data['month'], $data['confirmed_vacancies_fingerprint'], $data['confirmed_warnings_fingerprint'], $request->user())]);
    }

    public function previewConflict(Request $request, string $month, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        if (array_diff(array_keys($request->all()), ['place_id', 'employee_id']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar locul și angajatul propus.']]);
        }
        $data = $request->validate([
            'place_id' => ['required', 'string', 'max:128'],
            'employee_id' => ['present', 'nullable', 'integer', 'exists:employees,id'],
        ]);

        return response()->json(['data' => $rosters->previewConflict($month, $data['place_id'], $data['employee_id'], $request->user())]);
    }

    public function resolveConflict(Request $request, string $month, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $month = $this->validateMonth($month);
        $data = $request->validate(['preview_token' => ['required', 'uuid']]);

        return response()->json(['data' => $rosters->resolveConflict($month, $data['preview_token'], $request->user())]);
    }

    private function validateMonth(string $month): string
    {
        validator(['month' => $month], ['month' => ['required', 'date_format:Y-m']])->validate();

        return $month;
    }

    private function authorizeHeadNurse(Request $request): void
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
    }
}
