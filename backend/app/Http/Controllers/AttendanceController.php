<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AttendanceAbsence;
use App\Models\ClassifiedAbsence;
use App\Models\RosterAssignment;
use App\Services\AttendanceService;
use App\Services\ClassifiedAbsenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function code(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'admin', 403);

        return response()->json(['data' => $this->attendance->currentCode()]);
    }

    public function updateCode(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'admin', 403);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']], ['code.required' => 'Introduceți codul de prezență.', 'code.string' => 'Codul de prezență trebuie să fie text.', 'code.regex' => 'Codul de prezență trebuie să conțină exact 6 cifre.']);

        return response()->json(['data' => $this->attendance->setCode($data['code'])]);
    }

    public function clockIn(Request $request): JsonResponse
    {
        $data = $request->validate(['assignment_id' => ['required', 'integer', 'min:1'], 'code' => ['required', 'string', 'regex:/^[0-9]{6}$/']], ['assignment_id.required' => 'Selectați tura pentru care înregistrați prezența.', 'assignment_id.integer' => 'Identificatorul turei nu este valid.', 'assignment_id.min' => 'Identificatorul turei nu este valid.', 'code.required' => 'Introduceți codul de prezență.', 'code.string' => 'Codul de prezență trebuie să fie text.', 'code.regex' => 'Codul de prezență trebuie să conțină exact 6 cifre.']);
        $record = $this->attendance->clock('in', (int) $data['assignment_id'], $data['code'], $request->user());

        return response()->json(['data' => $this->attendance->attendanceData($record->load('corrections'))], 201);
    }

    public function clockOut(Request $request): JsonResponse
    {
        $data = $request->validate(['assignment_id' => ['required', 'integer', 'min:1'], 'code' => ['required', 'string', 'regex:/^[0-9]{6}$/']], ['assignment_id.required' => 'Selectați tura pentru care înregistrați prezența.', 'assignment_id.integer' => 'Identificatorul turei nu este valid.', 'assignment_id.min' => 'Identificatorul turei nu este valid.', 'code.required' => 'Introduceți codul de prezență.', 'code.string' => 'Codul de prezență trebuie să fie text.', 'code.regex' => 'Codul de prezență trebuie să conțină exact 6 cifre.']);
        $record = $this->attendance->clock('out', (int) $data['assignment_id'], $data['code'], $request->user());

        return response()->json(['data' => $this->attendance->attendanceData($record->load('corrections'))]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']], ['month.required' => 'Selectați luna pentru înregistrările de prezență.', 'month.date_format' => 'Luna trebuie să fie în formatul AAAA-LL.']);
        $role = $request->user()->application_role;
        abort_unless(in_array($role, ['employee', 'head_nurse'], true), 403);
        $employeeId = $role === 'employee' ? $request->user()->employee()->value('id') : null;
        abort_if($role === 'employee' && $employeeId === null, 403);
        $first = Carbon::createFromFormat('!Y-m', $data['month'], 'Europe/Bucharest')->startOfMonth()->toDateString();
        $last = Carbon::createFromFormat('!Y-m', $data['month'], 'Europe/Bucharest')->endOfMonth()->toDateString();
        $verificationLocked = DB::table('pontaj_reports')->whereDate('report_month', $data['month'].'-01')->whereIn('status', ['submitted', 'approved'])->exists();
        $assignments = RosterAssignment::query()->whereHas('roster', fn ($query) => $query->where('status', 'published'))
            ->whereHas('occurrence', fn ($query) => $query->whereBetween('roster_date', [$first, $last]))
            ->when($employeeId !== null, fn ($query) => $query->where('employee_id', $employeeId))
            ->whereNotNull('employee_id')->with(['employee.user', 'employee.professionalRole', 'occurrence.version.definition', 'attendance.corrections', 'reportedAbsence'])
            ->orderBy('shift_occurrence_id')->orderBy('place_key')->get();
        $classifiedAbsenceIds = $assignments->pluck('reportedAbsence.classified_absence_id')->filter()->unique()->values();
        $classifiedAbsenceVersions = $classifiedAbsenceIds->isEmpty() ? collect() : DB::table('classified_absences')->whereIn('id', $classifiedAbsenceIds)->pluck('version', 'id');
        $classifiedAbsenceDayIds = $assignments->pluck('reportedAbsence.classified_absence_day_id')->filter()->unique()->values();
        $classifiedAbsenceDayVersions = $classifiedAbsenceDayIds->isEmpty() ? collect() : DB::table('classified_absence_days')->whereIn('id', $classifiedAbsenceDayIds)->pluck('version', 'id');

        $rows = $assignments->map(function ($assignment) use ($classifiedAbsenceVersions, $classifiedAbsenceDayVersions): array {
            $record = $assignment->attendance;
            if ($record !== null && (int) $record->employee_id !== (int) $assignment->employee_id) {
                $record = null;
            }
            $absence = $assignment->reportedAbsence;
            if ($absence !== null && (int) $absence->employee_id !== (int) $assignment->employee_id) {
                $absence = null;
            }
            $starts = Carbon::createFromFormat('!Y-m-d H:i:s', $assignment->occurrence->roster_date->toDateString().' '.substr((string) $assignment->occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
            $endDate = $assignment->occurrence->version->ends_next_day ? $assignment->occurrence->roster_date->copy()->addDay() : $assignment->occurrence->roster_date;
            $ends = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate->toDateString().' '.substr((string) $assignment->occurrence->version->ends_local, 0, 8), 'Europe/Bucharest');
            $unrecordedStatus = Carbon::now('Europe/Bucharest')->lt($starts) ? 'scheduled' : (Carbon::now('Europe/Bucharest')->lt($ends) ? 'awaiting_clock_in' : 'not_recorded');

            return [
                'employee' => ['id' => (int) $assignment->employee_id, 'name' => $assignment->employee->user->name, 'professional_role' => $assignment->employee->professionalRole->name],
                'assignment' => ['id' => (int) $assignment->id, 'roster_version' => (int) $assignment->roster->version, 'roster_date' => $assignment->occurrence->roster_date->toDateString(), 'shift' => $assignment->occurrence->version->definition->name, 'starts_at' => $starts->toIso8601String(), 'ends_at' => $ends->toIso8601String()],
                'attendance' => $record === null ? null : $this->attendance->attendanceData($record),
                'absence' => $absence === null ? null : ['reported_by_user_id' => (int) $absence->reported_by_user_id, 'reported_at' => $absence->reported_at->toIso8601String()],
                'classified_absence' => $absence?->classified_absence_id === null ? null : ['id' => (int) $absence->classified_absence_id, 'day_id' => (int) $absence->classified_absence_day_id, 'classification' => 'Ab.', 'absence_version' => (int) $classifiedAbsenceVersions->get($absence->classified_absence_id), 'day_version' => (int) $classifiedAbsenceDayVersions->get($absence->classified_absence_day_id)],
                'effective_assignment' => ['assignment_id' => (int) $assignment->id, 'employee_id' => (int) $assignment->employee_id, 'assignment_history_id' => null],
                'status' => $record !== null ? ($record->clocked_in_at === null || $record->clocked_out_at === null ? 'incomplete' : (($record->clock_out_estimated || $record->clocked_in_provenance === 'estimated' || $record->clocked_out_provenance === 'estimated') && ! $record->verified ? 'requires_verification' : 'complete')) : ($absence !== null ? 'reported_absence' : $unrecordedStatus),
            ];
        });
        $currentAttendanceIds = $assignments->filter(fn ($assignment) => $assignment->attendance === null || (int) $assignment->attendance->employee_id === (int) $assignment->employee_id)->pluck('id');
        $currentAbsenceIds = $assignments->filter(fn ($assignment) => $assignment->reportedAbsence === null || (int) $assignment->reportedAbsence->employee_id === (int) $assignment->employee_id)->pluck('id');
        $monthStart = Carbon::createFromFormat('!Y-m', $data['month'], 'Europe/Bucharest')->startOfMonth()->utc();
        $monthEnd = Carbon::createFromFormat('!Y-m', $data['month'], 'Europe/Bucharest')->endOfMonth()->utc();
        $historical = Attendance::query()->with(['employee.user', 'corrections'])
            ->whereBetween('scheduled_starts_at', [$monthStart, $monthEnd])
            ->when($currentAttendanceIds->isNotEmpty(), fn ($query) => $query->whereNotIn('roster_assignment_id', $currentAttendanceIds))
            ->when($employeeId !== null, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderBy('scheduled_starts_at')->orderBy('id')->get()->map(function (Attendance $record): array {
                $snapshot = $record->assignment_snapshot;

                return [
                    'employee' => ['id' => (int) $record->employee_id, 'name' => $record->employee->user->name, 'professional_role' => $snapshot['professional_role'] ?? null],
                    'assignment' => ['id' => (int) $record->roster_assignment_id, 'roster_version' => (int) $record->roster_version, 'roster_date' => $snapshot['roster_date'], 'shift' => $snapshot['shift'] ?? null, 'starts_at' => $record->scheduled_starts_at->setTimezone('Europe/Bucharest')->toIso8601String(), 'ends_at' => $record->scheduled_ends_at->setTimezone('Europe/Bucharest')->toIso8601String()],
                    'attendance' => $this->attendance->attendanceData($record),
                    'absence' => null,
                    'status' => $record->clocked_in_at === null || $record->clocked_out_at === null ? 'incomplete' : (($record->clock_out_estimated || $record->clocked_in_provenance === 'estimated' || $record->clocked_out_provenance === 'estimated') && ! $record->verified ? 'requires_verification' : 'complete'),
                ];
            });
        $historicalAbsences = AttendanceAbsence::query()->whereNull('classified_absence_id')->whereRaw("assignment_snapshot->>'roster_date' between ? and ?", [$first, $last])
            ->when($currentAbsenceIds->isNotEmpty(), fn ($query) => $query->whereNotIn('roster_assignment_id', $currentAbsenceIds))
            ->when($employeeId !== null, fn ($query) => $query->where('employee_id', $employeeId))->orderBy('roster_assignment_id')->get()->map(function ($absence): array {
                $snapshot = $absence->assignment_snapshot;
                $date = Carbon::parse($snapshot['roster_date'], 'Europe/Bucharest');
                $starts = Carbon::createFromFormat('!Y-m-d H:i:s', $date->toDateString().' '.substr($snapshot['starts_local'], 0, 8), 'Europe/Bucharest');
                $endDate = $snapshot['ends_next_day'] ? $date->copy()->addDay() : $date;
                $ends = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate->toDateString().' '.substr($snapshot['ends_local'], 0, 8), 'Europe/Bucharest');

                return [
                    'employee' => ['id' => (int) $absence->employee_id, 'name' => $snapshot['employee_name'], 'professional_role' => $snapshot['professional_role']],
                    'assignment' => ['id' => (int) $absence->roster_assignment_id, 'roster_version' => (int) $absence->roster_version, 'roster_date' => $snapshot['roster_date'], 'shift' => $snapshot['shift'], 'starts_at' => $starts->toIso8601String(), 'ends_at' => $ends->toIso8601String()],
                    'attendance' => null,
                    'absence' => ['reported_by_user_id' => (int) $absence->reported_by_user_id, 'reported_at' => $absence->reported_at->toIso8601String()],
                    'status' => 'reported_absence',
                ];
            });
        $classifiedAbsences = DB::table('classified_absence_assignments as caa')
            ->join('classified_absences as ca', 'ca.id', '=', 'caa.classified_absence_id')
            ->join('classified_absence_days as cad', 'cad.id', '=', 'caa.classified_absence_day_id')
            ->whereBetween('caa.roster_date', [$first, $last])->where('ca.status', 'active')->where('cad.status', 'active')
            ->when($employeeId !== null, fn ($query) => $query->where('caa.original_employee_id', $employeeId))
            ->orderBy('caa.roster_date')->orderBy('caa.roster_assignment_id')
            ->get(['caa.*', 'ca.version as absence_version', 'ca.recorded_by_user_id', 'cad.version as day_version', 'cad.classification'])->map(function ($row): array {
                $snapshot = json_decode($row->assignment_snapshot, true, flags: JSON_THROW_ON_ERROR);
                $date = Carbon::parse($row->roster_date, 'Europe/Bucharest');
                $starts = Carbon::createFromFormat('!Y-m-d H:i:s', $date->toDateString().' '.substr($snapshot['starts_local'], 0, 8), 'Europe/Bucharest');
                $endDate = $snapshot['ends_next_day'] ? $date->copy()->addDay() : $date;
                $ends = Carbon::createFromFormat('!Y-m-d H:i:s', $endDate->toDateString().' '.substr($snapshot['ends_local'], 0, 8), 'Europe/Bucharest');

                return [
                    'employee' => ['id' => (int) $row->original_employee_id, 'name' => $snapshot['employee_name'], 'professional_role' => $snapshot['professional_role']],
                    'assignment' => ['id' => (int) $row->roster_assignment_id, 'roster_version' => (int) $row->roster_version, 'roster_date' => $row->roster_date, 'shift' => $snapshot['shift'], 'starts_at' => $starts->toIso8601String(), 'ends_at' => $ends->toIso8601String()],
                    'attendance' => null,
                    'absence' => ['reported_by_user_id' => (int) $row->recorded_by_user_id, 'reported_at' => $row->created_at],
                    'classified_absence' => ['id' => (int) $row->classified_absence_id, 'day_id' => (int) $row->classified_absence_day_id, 'classification' => $row->classification, 'absence_version' => (int) $row->absence_version, 'day_version' => (int) $row->day_version],
                    'effective_assignment' => ['assignment_id' => (int) $row->roster_assignment_id, 'employee_id' => $row->effective_employee_id === null ? null : (int) $row->effective_employee_id, 'assignment_history_id' => $row->assignment_history_id === null ? null : (int) $row->assignment_history_id],
                    'status' => 'reported_absence',
                ];
            });
        $rows = $rows->concat($historical)->concat($historicalAbsences)->concat($classifiedAbsences)->map(fn (array $row): array => [...$row, 'verification_locked' => $verificationLocked])->sort(function (array $left, array $right): int {
            $byStart = strtotime($left['assignment']['starts_at'] ?? $left['assignment']['roster_date'].'T00:00:00+00:00')
                <=> strtotime($right['assignment']['starts_at'] ?? $right['assignment']['roster_date'].'T00:00:00+00:00');

            return $byStart !== 0 ? $byStart : $left['assignment']['id'] <=> $right['assignment']['id'];
        })->values();

        return response()->json(['month' => $data['month'], 'data' => $rows]);
    }

    public function show(Request $request, Attendance $attendance): JsonResponse
    {
        $role = $request->user()->application_role;
        if ($role === 'employee') {
            abort_unless((int) $request->user()->employee()->value('id') === (int) $attendance->employee_id, 403);
        } else {
            abort_unless($role === 'head_nurse', 403);
        }

        return response()->json(['data' => $this->attendance->attendanceData($attendance->load('corrections'))]);
    }

    public function manual(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate([
            'assignment_id' => ['required', 'integer', 'min:1', 'exists:roster_assignments,id'],
            'clocked_in_at' => ['required', 'date'],
            'clocked_out_at' => ['required', 'date', 'after:clocked_in_at'],
            'verified' => ['required', 'accepted'],
        ], [
            'assignment_id.required' => 'Selectați tura pentru care completați prezența.',
            'assignment_id.integer' => 'Identificatorul turei nu este valid.',
            'assignment_id.min' => 'Identificatorul turei nu este valid.',
            'assignment_id.exists' => 'Tura selectată nu mai este disponibilă.',
            'clocked_in_at.required' => 'Introduceți ora de intrare.',
            'clocked_in_at.date' => 'Ora de intrare nu este validă.',
            'clocked_out_at.required' => 'Introduceți ora de ieșire.',
            'clocked_out_at.date' => 'Ora de ieșire nu este validă.',
            'clocked_out_at.after' => 'Ora de ieșire trebuie să fie după ora de intrare.',
            'verified.accepted' => 'Confirmați verificarea orelor înregistrate.',
        ]);

        $record = $this->attendance->recordManually((int) $data['assignment_id'], $data, $request->user());

        return response()->json(['data' => $this->attendance->attendanceData($record->load('corrections'))], 201);
    }

    public function verifySelection(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.assignment_id' => ['required', 'integer', 'min:1', 'distinct', 'exists:roster_assignments,id'],
            'items.*.attendance_id' => ['present', 'nullable', 'integer', 'min:1'],
            'items.*.expected_version' => ['present', 'nullable', 'integer', 'min:1'],
            'items.*.clocked_in_at' => ['required', 'date'],
            'items.*.clocked_out_at' => ['required', 'date', 'after:items.*.clocked_in_at'],
        ], [
            'items.required' => 'Selectați cel puțin o înregistrare pentru verificare.',
            'items.min' => 'Selectați cel puțin o înregistrare pentru verificare.',
            'items.*.clocked_out_at.after' => 'Ora de ieșire trebuie să fie după ora de intrare.',
        ]);

        return response()->json(['data' => $this->attendance->verifySelection($data['items'], $request->user())]);
    }

    public function correct(Request $request, Attendance $attendance): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate([
            'clocked_in_at' => ['sometimes', 'nullable', 'date'],
            'clocked_out_at' => ['sometimes', 'nullable', 'date'],
            'verified' => ['sometimes', 'boolean'],
        ], [
            'clocked_in_at.date' => 'Ora de intrare nu este validă.',
            'clocked_out_at.date' => 'Ora de ieșire nu este validă.',
        ]);

        return response()->json(['data' => $this->attendance->attendanceData($this->attendance->correct($attendance, $data, $request->user()))]);
    }

    public function absence(Request $request, ClassifiedAbsenceService $absences): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate(['assignment_id' => ['required', 'integer', 'exists:roster_assignments,id']], ['assignment_id.required' => 'Selectați tura pentru care raportați absența.', 'assignment_id.integer' => 'Identificatorul turei nu este valid.', 'assignment_id.exists' => 'Tura selectată nu mai este disponibilă.']);
        $absence = $absences->legacyReport((int) $data['assignment_id'], $request->user());

        return response()->json(['data' => ['id' => (int) $absence->id, 'assignment_id' => (int) $absence->roster_assignment_id, 'employee_id' => (int) $absence->employee_id, 'reported_at' => $absence->reported_at->toIso8601String(), 'absence_id' => (int) $absence->classified_absence_id, 'version' => (int) ClassifiedAbsence::query()->whereKey($absence->classified_absence_id)->value('version'), 'classification' => 'Ab.']], 201);
    }
}
