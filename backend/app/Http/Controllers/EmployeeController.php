<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\Qualification;

class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'head_doctor', 'admin'], true), 403);

        return response()->json(['data' => Employee::query()
            ->with(['user:id,name,email', 'professionalRole:id,code,name', 'qualifications' => fn ($query) => $query->whereIn('code', ['head_nurse_substitute', 'registrar_substitute']), 'contracts'])
            ->join('users', 'employees.user_id', '=', 'users.id')
            ->orderBy('users.name')
            ->select('employees.*')
            ->get()
            ->map(fn (Employee $employee): array => $this->profileData($employee))
            ->values()]);
    }

    public function show(Request $request, Employee $employee): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'head_doctor', 'admin'], true), 403);
        $employee->load(['user:id,name,email', 'professionalRole:id,code,name', 'qualifications' => fn ($query) => $query->whereIn('code', ['head_nurse_substitute', 'registrar_substitute']), 'contracts']);

        return response()->json(['data' => $this->profileData($employee)]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'admin'], true), 403);
        $qualificationIds = Qualification::query()->whereIn('code', ['head_nurse_substitute', 'registrar_substitute'])->pluck('id')->all();
        $data = $request->validate([
            'professional_role_id' => ['required', 'integer', 'exists:professional_roles,id'],
            'qualification_ids' => ['present', 'array'],
            'qualification_ids.*' => ['integer', 'distinct', Rule::in($qualificationIds)],
        ]);

        DB::transaction(function () use ($request, $employee, $data): void {
            $employee->professional_role_id = $data['professional_role_id'];
            $employee->save();
            $employee->qualifications()->syncWithPivotValues($data['qualification_ids'], [
                'assigned_by_user_id' => $request->user()->id,
                'assigned_at' => now(),
            ]);
        });

        $employee->refresh()->load(['user:id,name,email', 'professionalRole:id,code,name', 'qualifications' => fn ($query) => $query->whereIn('code', ['head_nurse_substitute', 'registrar_substitute']), 'contracts']);

        return response()->json(['data' => $this->profileData($employee)]);
    }

    private function profileData(Employee $employee): array
    {
        return [
            'id' => $employee->id,
            'name' => $employee->user->name,
            'email' => $employee->user->email,
            'professional_role' => [
                'id' => $employee->professionalRole->id,
                'code' => $employee->professionalRole->code,
                'name' => $employee->professionalRole->name,
            ],
            'qualifications' => $employee->qualifications->map(fn ($qualification): array => [
                'id' => $qualification->id,
                'code' => $qualification->code,
                'name' => $qualification->name,
            ])->values(),
            'contracts' => $employee->contracts->map(fn ($contract): array => [
                'id' => $contract->id,
                'weekly_hours' => $contract->weekly_hours,
                'effective_from' => $contract->effective_from->format('Y-m-d'),
                'effective_to' => $contract->effective_to?->format('Y-m-d'),
            ])->values(),
        ];
    }
}
