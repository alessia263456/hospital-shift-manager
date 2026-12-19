<?php

namespace App\Http\Controllers;

use App\Models\ShiftDefinition;
use App\Services\RosterCutoff;
use App\Services\RosterLifecycleService;
use App\Services\ShiftOccurrenceSynchronizer;
use App\Services\StaffingRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShiftDefinitionController extends Controller
{
    private const CODES = ['weekday_morning', 'weekday_afternoon', 'weekday_night', 'weekend_morning', 'weekend_night'];

    public function index(Request $request): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        $effectiveBy = Carbon::now('Europe/Bucharest')->addMonth()->startOfMonth()->toDateString();
        $definitions = ShiftDefinition::query()->whereIn('code', self::CODES)->get()->keyBy('code');
        $roles = DB::table('professional_roles')->orderBy('id')->get()->keyBy('id');
        $result = [];

        foreach (self::CODES as $code) {
            $definition = $definitions->get($code);
            abort_if(! $definition, 503);
            $version = $definition->versions()->whereDate('effective_from', '<=', $effectiveBy)
                ->orderByDesc('effective_from')->orderByDesc('version_number')->first();
            abort_if(! $version, 503);
            $requirements = $version->requirements()->with(['professionalRole', 'qualifications'])->orderBy('professional_role_id')->get();
            $careCount = $requirements->filter(fn ($requirement): bool => in_array($requirement->professionalRole->code, StaffingRole::CARE_ROLES, true))->sum('required_count');
            $careRequirement = $requirements->first(fn ($requirement): bool => $requirement->professionalRole->code === StaffingRole::CARE_ROLE)
                ?? $requirements->first(fn ($requirement): bool => $requirement->professionalRole->code === 'infirmier');

            $result[] = [
                'id' => $definition->id,
                'code' => $definition->code,
                'name' => $definition->name,
                'version' => [
                    'id' => $version->id,
                    'version_number' => $version->version_number,
                    'effective_from' => $version->effective_from->format('Y-m-d'),
                    'day_class' => $version->day_class,
                    'starts_local' => substr((string) $version->starts_local, 0, 8),
                    'ends_local' => substr((string) $version->ends_local, 0, 8),
                    'ends_next_day' => $version->ends_next_day,
                    'shift_period' => $version->shift_period,
                    'is_night' => $version->is_night,
                ],
                'starts_local' => substr((string) $version->starts_local, 0, 8),
                'ends_local' => substr((string) $version->ends_local, 0, 8),
                'ends_next_day' => $version->ends_next_day,
                'shift_period' => $version->shift_period,
                'is_night' => $version->is_night,
                'day_class' => $version->day_class,
                'requirements' => $requirements->filter(fn ($requirement): bool => $requirement->professionalRole->code !== 'infirmier' || $careRequirement?->id === $requirement->id)->map(fn ($requirement): array => [
                    'id' => $requirement->id,
                    'role_code' => in_array($requirement->professionalRole->code, StaffingRole::CARE_ROLES, true) ? StaffingRole::CARE_ROLE : $requirement->professionalRole->code,
                    'role_name' => StaffingRole::label($requirement->professionalRole->code, $requirement->professionalRole->name),
                    'eligible_role_codes' => StaffingRole::eligibleCodes($requirement->professionalRole->code, $code),
                    'required_count' => in_array($requirement->professionalRole->code, StaffingRole::CARE_ROLES, true) ? (int) $careCount : (int) $requirement->required_count,
                    'qualifications' => $requirement->qualifications->map(fn ($qualification): array => ['id' => $qualification->id, 'code' => $qualification->code, 'name' => $qualification->name])->values()->all(),
                    'places' => (in_array($requirement->professionalRole->code, StaffingRole::CARE_ROLES, true) ? (int) $careCount : (int) $requirement->required_count) === 0
                        ? []
                        : collect(range(1, in_array($requirement->professionalRole->code, StaffingRole::CARE_ROLES, true) ? (int) $careCount : (int) $requirement->required_count))->map(fn (int $number): array => ['number' => $number])->values()->all(),
                ])->values()->all(),
            ];
        }

        return response()->json(['data' => $result, 'meta' => ['professional_roles' => $roles->map(fn ($role): array => ['id' => $role->id, 'code' => $role->code, 'name' => $role->name])->values()->all()]]);
    }

    public function update(Request $request, ShiftOccurrenceSynchronizer $synchronizer, RosterCutoff $cutoff, RosterLifecycleService $rosters): JsonResponse
    {
        $this->authorizeHeadNurse($request);
        if (array_diff(array_keys($request->all()), ['definitions']) !== []) {
            throw ValidationException::withMessages(['request' => ['Sunt permise doar definițiile fixe de tură.']]);
        }
        foreach ((array) $request->input('definitions', []) as $definition) {
            if (is_array($definition) && array_diff(array_keys($definition), ['code', 'requirements']) !== []) {
                throw ValidationException::withMessages(['definitions' => ['Codurile, orele și tipurile turelor sunt fixe.']]);
            }
            foreach ((array) (is_array($definition) ? ($definition['requirements'] ?? []) : []) as $requirement) {
                if (is_array($requirement) && array_diff(array_keys($requirement), ['role_code', 'required_count', 'qualification_codes']) !== []) {
                    throw ValidationException::withMessages(['definitions' => ['Cerința poate conține doar rol, număr și calificări.']]);
                }
            }
        }
        $roleCodes = DB::table('professional_roles')->pluck('code')->all();
        $qualificationCodes = DB::table('qualifications')->whereIn('code', ['head_nurse_substitute', 'registrar_substitute'])->pluck('code')->all();
        $data = $request->validate([
            'definitions' => ['required', 'array', 'size:5'],
            'definitions.*.code' => ['required', 'string', 'distinct', Rule::in(self::CODES)],
            'definitions.*.requirements' => ['required', 'array'],
            'definitions.*.requirements.*.role_code' => ['required', 'string', Rule::in($roleCodes)],
            'definitions.*.requirements.*.required_count' => ['required', 'integer', 'min:0', 'max:32767'],
            'definitions.*.requirements.*.qualification_codes' => ['present', 'array'],
            'definitions.*.requirements.*.qualification_codes.*' => ['string', Rule::in($qualificationCodes)],
        ]);

        $codes = collect($data['definitions'])->pluck('code')->sort()->values()->all();
        if ($codes !== collect(self::CODES)->sort()->values()->all()) {
            throw ValidationException::withMessages(['definitions' => ['Trebuie configurate toate cele cinci tipuri fixe de tură.']]);
        }
        foreach ($data['definitions'] as $definition) {
            $definitionRoles = collect($definition['requirements'])->pluck('role_code');
            if ($definitionRoles->duplicates()->isNotEmpty()) {
                throw ValidationException::withMessages(['definitions' => ['Un rol poate apărea o singură dată în fiecare tip de tură.']]);
            }
            foreach ($definition['requirements'] as $requirement) {
                if (! is_int($requirement['required_count'])) {
                    throw ValidationException::withMessages(['definitions' => ['Numărul de locuri trebuie trimis ca număr întreg.']]);
                }
                if ($requirement['role_code'] === 'medic-sef' && $requirement['required_count'] !== 0) {
                    throw ValidationException::withMessages(['definitions' => ['Medicul șef nu face parte din planificarea turelor.']]);
                }
                if ($requirement['role_code'] === 'infirmier' && $requirement['required_count'] !== 0) {
                    throw ValidationException::withMessages(['definitions' => ['Folosește numărul comun Infirmier/Îngrijitor.']]);
                }
                if (in_array($requirement['role_code'], ['asistenta-sefa', 'registrator'], true) && $requirement['required_count'] > 1) {
                    throw ValidationException::withMessages(['definitions' => ['Numărul pentru Asistentă șefă și Registrator poate fi 0 sau 1.']]);
                }
                if ($requirement['qualification_codes'] !== []) {
                    throw ValidationException::withMessages(['definitions' => ['Calificările de înlocuitor se atribuie angajaților, nu turelor.']]);
                }
            }
        }

        $effectiveFrom = Carbon::now('Europe/Bucharest')->addMonth()->startOfMonth()->toDateString();
        $targetMonth = substr($effectiveFrom, 0, 7);
        DB::transaction(function () use ($data, $request, $effectiveFrom, $targetMonth, $roleCodes, $synchronizer, $cutoff): void {
            $cutoff->lockMonth($targetMonth);
            $cutoff->assertUnpublished($targetMonth);
            $definitions = ShiftDefinition::query()->whereIn('code', self::CODES)->orderBy('id')->lockForUpdate()->get()->keyBy('code');
            if ($definitions->count() !== count(self::CODES)) {
                abort(503);
            }
            $roleIds = DB::table('professional_roles')->whereIn('code', $roleCodes)->pluck('id', 'code');
            $qualificationIds = DB::table('qualifications')->whereIn('code', ['head_nurse_substitute', 'registrar_substitute'])->pluck('id', 'code');

            foreach ($data['definitions'] as $item) {
                $definition = $definitions->get($item['code']);
                $definition->versions()->whereDate('effective_from', $effectiveFrom)->lockForUpdate()->get();
                $versionNumber = ((int) $definition->versions()->max('version_number')) + 1;
                $base = $definition->versions()->whereDate('effective_from', '<=', $effectiveFrom)
                    ->orderByDesc('effective_from')->orderByDesc('version_number')->firstOrFail();
                $version = $definition->versions()->create([
                    'version_number' => $versionNumber,
                    'effective_from' => $effectiveFrom,
                    'day_class' => $base->day_class,
                    'starts_local' => $base->starts_local,
                    'ends_local' => $base->ends_local,
                    'ends_next_day' => $base->ends_next_day,
                    'shift_period' => $base->shift_period,
                    'is_night' => $base->is_night,
                    'created_by_user_id' => $request->user()->id,
                ]);

                foreach ($item['requirements'] as $requirementInput) {
                    if ($requirementInput['role_code'] === 'infirmier') {
                        continue;
                    }
                    $requirement = $version->requirements()->create([
                        'professional_role_id' => $roleIds[$requirementInput['role_code']],
                        'required_count' => $requirementInput['required_count'],
                        'designated_employee_id' => null,
                    ]);
                    $requirement->qualifications()->sync(collect($requirementInput['qualification_codes'])->map(fn (string $code): int => (int) $qualificationIds[$code])->all());
                }
                $synchronizer->synchronizeDrafts($version);
            }
            $cutoff->bumpVersion($targetMonth);
        });

        $rosters->revalidateExternalChange($targetMonth);

        return $this->index($request);
    }

    private function authorizeHeadNurse(Request $request): void
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
    }
}
