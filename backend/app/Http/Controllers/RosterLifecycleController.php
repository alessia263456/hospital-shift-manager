<?php

namespace App\Http\Controllers;

use App\Services\RosterLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RosterLifecycleController extends Controller
{
    public function show(Request $request, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => $rosters->read($data['month'])]);
    }

    public function generate(Request $request, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        if (array_diff(array_keys($request->all()), ['month']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar luna registrului.']]);
        }
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        try {
            return response()->json(['data' => $rosters->generate($data['month'], $request->user())]);
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => 'Generarea registrului nu este disponibilă momentan.'], 503);
        }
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
