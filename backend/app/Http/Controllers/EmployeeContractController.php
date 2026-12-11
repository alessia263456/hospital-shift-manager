<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeContract;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeContractController extends Controller
{
    public function store(Request $request, Employee $employee): JsonResponse
    {
        abort_unless($request->user()->application_role === 'admin', 403);
        $data = $request->validate([
            'weekly_hours' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999.99'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ]);

        $contract = DB::transaction(function () use ($employee, $data): EmployeeContract {
            $effectiveFrom = Carbon::createFromFormat('Y-m-d', $data['effective_from'])->startOfDay();
            $periods = $employee->contracts()->lockForUpdate()->get();
            $current = $periods->firstWhere('effective_to', null);
            foreach ($periods as $period) {
                if ($current && $period->id === $current->id) {
                    continue;
                }
                $periodStart = Carbon::parse($period->effective_from)->startOfDay();
                $periodEnd = $period->effective_to ? Carbon::parse($period->effective_to)->startOfDay() : null;
                if ($effectiveFrom->greaterThanOrEqualTo($periodStart) && ($periodEnd === null || $effectiveFrom->lessThanOrEqualTo($periodEnd))) {
                    throw ValidationException::withMessages(['effective_from' => ['Data se suprapune cu o perioadă contractuală existentă.']]);
                }
            }
            if ($current) {
                if ($effectiveFrom->lessThanOrEqualTo(Carbon::parse($current->effective_from)->startOfDay())) {
                    throw ValidationException::withMessages(['effective_from' => ['Noua perioadă trebuie să înceapă după începutul contractului curent.']]);
                }
                $current->effective_to = $effectiveFrom->copy()->subDay()->toDateString();
                $current->save();
            }

            return $employee->contracts()->create([
                'weekly_hours' => $data['weekly_hours'],
                'effective_from' => $data['effective_from'],
                'effective_to' => null,
            ]);
        });

        return response()->json(['data' => [
            'id' => $contract->id,
            'weekly_hours' => $contract->weekly_hours,
            'effective_from' => $contract->effective_from->format('Y-m-d'),
            'effective_to' => null,
        ]], 201);
    }
}
