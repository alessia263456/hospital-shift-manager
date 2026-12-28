<?php

namespace App\Http\Controllers;

use App\Models\ClassifiedAbsence;
use App\Models\ClassifiedAbsenceAssignment;
use App\Services\ClassifiedAbsenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClassifiedAbsenceController extends Controller
{
    public function preview(Request $request, ClassifiedAbsenceService $absences): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate(['employee_id' => ['required', 'integer', 'exists:employees,id'], 'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date']]);

        return response()->json(['data' => $absences->preview((int) $data['employee_id'], $data['start_date'], $data['end_date'])]);
    }

    public function index(Request $request, ClassifiedAbsenceService $absences): JsonResponse
    {
        $role = $request->user()->application_role;
        abort_unless(in_array($role, ['head_nurse', 'employee'], true), 403);
        $data = $request->validate(['month' => ['sometimes', 'required', 'date_format:Y-m']]);
        abort_if($role === 'employee' && empty($data['month']), 422, 'Angajații trebuie să selecteze luna pentru a-și consulta absențele.');
        abort_if($role === 'employee' && $request->user()->employee === null, 403);

        return response()->json(['data' => $absences->month($data['month'] ?? null, $request->user())]);
    }

    public function show(Request $request, ClassifiedAbsence $absence, ClassifiedAbsenceService $absences): JsonResponse
    {
        $role = $request->user()->application_role;
        abort_unless(in_array($role, ['head_nurse', 'employee'], true), 403);
        $employeeId = $role === 'employee' ? $request->user()->employee?->id : null;
        abort_if($role === 'employee' && $employeeId === null, 403);

        return response()->json(['data' => $absences->show($absence->load(['days', 'assignments']), $employeeId === null ? null : (int) $employeeId)]);
    }

    public function store(Request $request, ClassifiedAbsenceService $absences): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate(['employee_id' => ['required', 'integer', 'exists:employees,id'], 'classification' => ['required', Rule::in(['CO', 'CM', 'E', 'Ab.'])], 'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'], 'preview_version' => ['required', 'string']]);

        $absence = $absences->create($data, $request->user());

        return response()->json(['data' => $absences->show($absence->load(['days', 'assignments']), null)], 201);
    }

    public function update(Request $request, ClassifiedAbsence $absence, ClassifiedAbsenceService $absences): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate(['expected_version' => ['required', 'integer', 'min:1'], 'changes' => ['sometimes', 'array', 'min:1'], 'changes.*' => ['required', 'array:date,classification'], 'changes.*.date' => ['required', 'date_format:Y-m-d'], 'changes.*.classification' => ['required', Rule::in(['CO', 'CM', 'E', 'Ab.'])], 'remove_dates' => ['sometimes', 'array', 'min:1'], 'remove_dates.*' => ['required', 'date_format:Y-m-d']]);
        abort_if(empty($data['changes']) && empty($data['remove_dates']), 422, 'Indicați datele care trebuie modificate sau anulate.');

        return response()->json(['data' => $absences->edit($absence, $data, $request->user())]);
    }

    public function cancel(Request $request, ClassifiedAbsence $absence, ClassifiedAbsenceService $absences): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate(['expected_version' => ['required', 'integer', 'min:1'], 'dates' => ['sometimes', 'array', 'min:1'], 'dates.*' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $absences->cancel($absence, $data, $request->user())]);
    }

    public function replacementDecision(Request $request, ClassifiedAbsence $absence, ClassifiedAbsenceAssignment $assignment, ClassifiedAbsenceService $absences): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate(['expected_version' => ['required', 'integer', 'min:1'], 'decision' => ['required', Rule::in(['not_needed', 'search'])]]);

        return response()->json(['data' => $absences->replacementDecision($absence, $assignment, $data, $request->user())]);
    }
}
