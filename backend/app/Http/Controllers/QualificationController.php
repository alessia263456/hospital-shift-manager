<?php

namespace App\Http\Controllers;

use App\Models\Qualification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QualificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'head_doctor', 'admin'], true), 403);

        return response()->json(['data' => Qualification::query()
            ->whereIn('code', ['head_nurse_substitute', 'registrar_substitute'])
            ->orderBy('name')
            ->get(['id', 'code', 'name'])]);
    }
}
