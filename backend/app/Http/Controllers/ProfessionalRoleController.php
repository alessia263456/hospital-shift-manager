<?php

namespace App\Http\Controllers;

use App\Models\ProfessionalRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfessionalRoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['head_nurse', 'head_doctor', 'admin'], true), 403);

        return response()->json(['data' => ProfessionalRole::query()->orderBy('name')->get(['id', 'code', 'name'])]);
    }
}
