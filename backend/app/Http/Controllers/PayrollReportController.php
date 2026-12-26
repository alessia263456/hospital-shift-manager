<?php

namespace App\Http\Controllers;

use App\Services\PayrollReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PayrollReportController extends Controller
{
    public function __construct(private readonly PayrollReportService $reports) {}

    public function index(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'head_doctor'], true), 403);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => $this->reports->read($data['month'])]);
    }

    public function submit(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_nurse', 403);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => $this->reports->submit($data['month'], $request->user())], 201);
    }

    public function return(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_doctor', 403);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'reason' => ['required', 'string', 'min:8', 'max:2000'],
        ], ['reason.required' => 'Introduceți motivul returnării.', 'reason.min' => 'Motivul returnării trebuie să conțină cel puțin 8 caractere.']);

        return response()->json(['data' => $this->reports->return($data['month'], $data['reason'], $request->user())]);
    }

    public function approve(Request $request): JsonResponse
    {
        abort_unless($request->user()->application_role === 'head_doctor', 403);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => $this->reports->approve($data['month'], $request->user())]);
    }
}
