<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\ProfessionalRole;
use App\Models\Qualification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    private const QUALIFICATION_CODES = ['head_nurse_substitute', 'registrar_substitute'];

    public function index(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'head_doctor', 'admin'], true), 403);

        return response()->json(['data' => Employee::query()->whereNull('removed_at')
            ->with(['user:id,name,email,application_role', 'professionalRole:id,code,name', 'qualifications' => fn ($query) => $query->whereIn('code', self::QUALIFICATION_CODES), 'contracts'])
            ->join('users', 'employees.user_id', '=', 'users.id')->orderBy('users.name')->select('employees.*')->get()
            ->map(fn (Employee $employee): array => $this->profileData($employee))->values()]);
    }

    public function show(Request $request, Employee $employee): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'head_doctor', 'admin'], true), 403);
        abort_if($employee->removed_at !== null, 404);
        $employee->load($this->profileRelations());

        return response()->json(['data' => $this->profileData($employee)]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'admin', 403);
        $qualificationIds = $this->qualificationIds();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'professional_role_id' => ['required', 'integer', 'exists:professional_roles,id'],
            'qualification_ids' => ['present', 'array'],
            'qualification_ids.*' => ['integer', 'distinct', Rule::in($qualificationIds)],
            'password' => ['required', 'string', 'min:15', 'confirmed'],
            'weekly_hours' => ['nullable', 'required_with:effective_from', 'numeric', 'gt:0', 'max:999.99'],
            'effective_from' => ['nullable', 'required_with:weekly_hours', 'date_format:Y-m-d'],
        ]);
        $professionalRole = ProfessionalRole::query()->findOrFail($data['professional_role_id']);
        $applicationRole = $this->applicationRoleFor($professionalRole);

        if ($applicationRole === 'head_doctor' && ! $this->hasActiveLeader('head_doctor')) {
            return response()->json(['message' => 'Primul cont Medic șef este administrat de administratorul serverului.'], 409);
        }

        $employee = DB::transaction(function () use ($data, $applicationRole, $request): Employee {
            $user = new User;
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->password = $data['password'];
            $user->application_role = $applicationRole;
            $user->save();
            $employee = Employee::query()->create(['user_id' => $user->id, 'professional_role_id' => $data['professional_role_id']]);
            $this->syncQualifications($employee, $data['qualification_ids'], $request->user()->id);
            if (isset($data['weekly_hours'], $data['effective_from'])) {
                $employee->contracts()->create(['weekly_hours' => $data['weekly_hours'], 'effective_from' => $data['effective_from']]);
            }

            return $employee;
        });

        return response()->json(['data' => $this->freshProfile($employee)], 201);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $admin = $request->user()->application_role === 'admin';
        abort_unless($admin || $request->user()->application_role === 'head_nurse', 403);
        abort_if($employee->removed_at !== null, 404);
        abort_if(! $admin && ($request->exists('name') || $request->exists('email')), 403);
        if ($employee->user->application_role === 'admin') {
            abort(403);
        }

        $qualificationIds = $this->qualificationIds();
        $data = $request->validate([
            'name' => [$admin ? 'sometimes' : 'prohibited', 'string', 'min:1', 'max:255'],
            'email' => [$admin ? 'sometimes' : 'prohibited', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee->user_id)],
            'professional_role_id' => ['required', 'integer', 'exists:professional_roles,id'],
            'qualification_ids' => ['present', 'array'],
            'qualification_ids.*' => ['integer', 'distinct', Rule::in($qualificationIds)],
        ]);
        $professionalRole = ProfessionalRole::query()->findOrFail($data['professional_role_id']);
        $derivedRole = $this->applicationRoleFor($professionalRole);
        if (! $admin && $derivedRole !== 'employee') {
            abort(403);
        }

        DB::transaction(function () use ($employee, $data, $derivedRole, $request): void {
            $this->lockActiveLeaders();
            $locked = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $lockedUser = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
            $oldRole = $lockedUser->application_role;
            if ($oldRole !== 'head_doctor' && $derivedRole === 'head_doctor' && ! $this->hasActiveLeader('head_doctor')) {
                abort(409, 'Primul cont Medic șef este administrat de administratorul serverului.');
            }
            if ($oldRole !== $derivedRole && in_array($oldRole, ['head_nurse', 'head_doctor'], true) && ! $this->hasSuccessor($oldRole, $locked->id)) {
                abort(409, 'Nu se poate elimina ultimul lider activ fără un succesor activ.');
            }
            $locked->professional_role_id = $data['professional_role_id'];
            $locked->save();
            $this->syncQualifications($locked, $data['qualification_ids'], $request->user()->id);
            $emailChanged = isset($data['email']) && $data['email'] !== $lockedUser->email;
            if (isset($data['name'])) {
                $lockedUser->name = $data['name'];
            }
            if (isset($data['email'])) {
                $lockedUser->email = $data['email'];
            }
            $lockedUser->application_role = $derivedRole;
            $lockedUser->save();
            if ($emailChanged) {
                DB::table('sessions')->where('user_id', $lockedUser->id)->delete();
            }
        });

        return response()->json(['data' => $this->freshProfile($employee->refresh())]);
    }

    public function resetPassword(Request $request, Employee $employee): Response
    {
        abort_unless($request->user()->application_role === 'admin', 403);
        abort_if($employee->removed_at !== null || $employee->user->application_role === 'admin', 409);
        $data = $request->validate(['password' => ['required', 'string', 'min:15', 'confirmed']]);
        DB::transaction(function () use ($request, $employee, $data): void {
            $locked = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
            $user->password = $data['password'];
            $user->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('employee_account_events')->insert(['employee_id' => $locked->id, 'actor_user_id' => $request->user()->id, 'event_type' => 'password_reset', 'created_at' => now()]);
        });

        return response()->noContent();
    }

    public function updateShiftPremium(Request $request, Employee $employee): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        abort_if($employee->removed_at !== null, 404);
        $data = $request->validate(['shift_premium_eligible' => ['required', 'boolean']]);
        $employee->shift_premium_eligible = (bool) $data['shift_premium_eligible'];
        $employee->save();

        return response()->json(['data' => $this->freshProfile($employee->refresh())]);
    }

    public function destroy(Request $request, Employee $employee): Response
    {
        abort_unless($request->user()->application_role === 'admin', 403);
        abort_if($employee->removed_at !== null || $employee->user->application_role === 'admin', 404);
        DB::transaction(function () use ($request, $employee): void {
            $this->lockActiveLeaders();
            $locked = Employee::query()->whereKey($employee->id)->lockForUpdate()->firstOrFail();
            $user = User::query()->whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
            if (in_array($user->application_role, ['head_nurse', 'head_doctor'], true) && ! $this->hasSuccessor($user->application_role, $locked->id)) {
                abort(409, 'Nu se poate elimina ultimul lider activ fără un succesor activ.');
            }
            $locked->removed_at = now();
            $locked->removed_by_user_id = $request->user()->id;
            $locked->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('employee_account_events')->insert(['employee_id' => $locked->id, 'actor_user_id' => $request->user()->id, 'event_type' => 'removed', 'created_at' => now()]);
        });

        return response()->noContent();
    }

    private function profileRelations(): array
    {
        return ['user:id,name,email,application_role', 'professionalRole:id,code,name', 'qualifications' => fn ($query) => $query->whereIn('code', self::QUALIFICATION_CODES), 'contracts'];
    }

    private function freshProfile(Employee $employee): array
    {
        return $this->profileData($employee->load($this->profileRelations()));
    }

    private function profileData(Employee $employee): array
    {
        return [
            'id' => $employee->id, 'name' => $employee->user->name, 'email' => $employee->user->email,
            'application_role' => $employee->user->application_role,
            'shift_premium_eligible' => (bool) $employee->shift_premium_eligible,
            'shift_premium_eligible' => (bool) $employee->shift_premium_eligible,
            'professional_role' => ['id' => $employee->professionalRole->id, 'code' => $employee->professionalRole->code, 'name' => $employee->professionalRole->name],
            'qualifications' => $employee->qualifications->map(fn ($qualification): array => ['id' => $qualification->id, 'code' => $qualification->code, 'name' => $qualification->name])->values(),
            'contracts' => $employee->contracts->map(fn ($contract): array => ['id' => $contract->id, 'weekly_hours' => $contract->weekly_hours, 'effective_from' => $contract->effective_from->format('Y-m-d'), 'effective_to' => $contract->effective_to?->format('Y-m-d')])->values(),
        ];
    }

    private function qualificationIds(): array
    {
        return Qualification::query()->whereIn('code', self::QUALIFICATION_CODES)->pluck('id')->all();
    }

    private function syncQualifications(Employee $employee, array $ids, int $actorId): void
    {
        $employee->qualifications()->syncWithPivotValues($ids, ['assigned_by_user_id' => $actorId, 'assigned_at' => now()]);
    }

    private function applicationRoleFor(ProfessionalRole $role): string
    {
        return match ($role->code) {
            'medic-sef' => 'head_doctor', 'asistenta-sefa' => 'head_nurse', default => 'employee',
        };
    }

    private function hasActiveLeader(string $role): bool
    {
        return Employee::query()->whereNull('removed_at')
            ->whereHas('user', fn ($query) => $query->where('application_role', $role))
            ->whereHas('professionalRole', fn ($query) => $query->where('code', $this->professionalCodeFor($role)))->exists();
    }

    private function hasSuccessor(string $role, int $exceptEmployeeId): bool
    {
        return Employee::query()->whereNull('removed_at')->where('id', '<>', $exceptEmployeeId)
            ->whereHas('user', fn ($query) => $query->where('application_role', $role))
            ->whereHas('professionalRole', fn ($query) => $query->where('code', $this->professionalCodeFor($role)))->exists();
    }

    private function lockActiveLeaders(): void
    {
        Employee::query()->whereNull('removed_at')
            ->whereHas('user', fn ($query) => $query->whereIn('application_role', ['head_nurse', 'head_doctor']))
            ->whereHas('professionalRole', fn ($query) => $query->whereIn('code', ['asistenta-sefa', 'medic-sef']))
            ->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function professionalCodeFor(string $role): string
    {
        return $role === 'head_nurse' ? 'asistenta-sefa' : 'medic-sef';
    }
}
