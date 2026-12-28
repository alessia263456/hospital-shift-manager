<?php

namespace App\Http\Controllers;

use App\Models\ClassifiedAbsence;
use App\Models\EmergencyReplacementOffer;
use App\Services\EmergencyReplacementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class EmergencyReplacementController
{
    public function candidates(ClassifiedAbsence $absence, EmergencyReplacementService $service): JsonResponse
    {
        abort_unless(request()->user()?->application_role === 'head_nurse', 403);

        return response()->json(['data' => $service->candidates($absence)]);
    }

    public function launch(Request $request, ClassifiedAbsence $absence, EmergencyReplacementService $service): JsonResponse
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
        $data = $request->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'searches' => ['required', 'array', 'min:1'],
            'searches.*.absence_assignment_id' => ['required', 'integer', 'distinct', 'min:1'],
            'searches.*.candidate_employee_ids' => ['required', 'array', 'min:1'],
            'searches.*.candidate_employee_ids.*' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $service->launch($absence, (int) $data['expected_version'], $data['searches'], $request->user())], 201);
    }

    public function index(Request $request, EmergencyReplacementService $service): JsonResponse
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
        $data = $request->validate(['absence_id' => ['required', 'integer', 'exists:classified_absences,id']]);

        return response()->json(['data' => $service->forAbsence((int) $data['absence_id'])]);
    }

    public function overview(Request $request, EmergencyReplacementService $service): JsonResponse
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);

        return response()->json(['data' => $service->overview()]);
    }

    public function mine(Request $request, EmergencyReplacementService $service): JsonResponse
    {
        abort_unless($request->user()?->application_role === 'employee', 403);

        return response()->json(['data' => $service->mine($request->user())]);
    }

    public function respond(Request $request, EmergencyReplacementOffer $offer, EmergencyReplacementService $service): JsonResponse
    {
        abort_unless($request->user()?->application_role === 'employee', 403);
        $data = $request->validate(['decision' => ['required', 'in:accept,decline']]);
        $result = $service->respond($offer, $data['decision'], $request->user());

        return response()->json(['data' => $result['data']], $result['http_status']);
    }

    public function decide(Request $request, EmergencyReplacementOffer $offer, EmergencyReplacementService $service): JsonResponse
    {
        abort_unless($request->user()?->application_role === 'head_nurse', 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);
        $result = $service->decide($offer, $data['decision'], $request->user());

        return response()->json(['data' => $result['data']], $result['http_status']);
    }
}
