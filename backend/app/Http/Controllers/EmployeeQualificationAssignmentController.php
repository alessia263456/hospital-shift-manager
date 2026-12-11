<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Qualification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeQualificationAssignmentController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'admin'], true), 403);

        $qualificationIds = Qualification::query()
            ->whereIn('code', ['head_nurse_substitute', 'registrar_substitute'])
            ->pluck('id')
            ->all();

        $data = $request->validate([
            'assignments' => ['required', 'array', 'min:1'],
            'assignments.*.employee_id' => ['required', 'integer', 'distinct', 'exists:employees,id'],
            'assignments.*.qualification_ids' => ['present', 'array'],
            'assignments.*.qualification_ids.*' => ['integer', 'distinct', Rule::in($qualificationIds)],
        ]);

        $assignments = collect($data['assignments']);
        $employeeIds = $assignments->pluck('employee_id')->map(fn ($id): int => (int) $id)->all();

        DB::transaction(function () use ($request, $assignments, $employeeIds): void {
            $employees = Employee::query()
                ->whereIn('id', $employeeIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            abort_unless($employees->count() === count($employeeIds), 404);

            foreach ($assignments as $assignment) {
                $employee = $employees->get((int) $assignment['employee_id']);
                $employee->qualifications()->syncWithPivotValues($assignment['qualification_ids'], [
                    'assigned_by_user_id' => $request->user()->id,
                    'assigned_at' => now(),
                ]);
            }
        });

        return response()->json(['data' => $assignments->map(fn (array $assignment): array => [
            'employee_id' => (int) $assignment['employee_id'],
            'qualification_ids' => array_map('intval', $assignment['qualification_ids']),
        ])->values()]);
    }
}
