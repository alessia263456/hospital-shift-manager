<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class SessionAuthController extends Controller
{
    public function login(Request $request): Response
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->attempt($credentials)) {
            throw ValidationException::withMessages([
                'email' => [trans('auth.failed')],
            ]);
        }

        if ($request->user()->employee()->whereNotNull('removed_at')->exists()) {
            Auth::guard('web')->logout();
            throw ValidationException::withMessages(['email' => [trans('auth.failed')]]);
        }

        $request->session()->regenerate();
        $request->session()->put('last_activity_at', now()->timestamp);

        return response()->noContent();
    }

    public function currentUser(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'id' => $user->id,
            'employee_id' => $user->application_role === 'head_nurse' ? $user->employee()->value('id') : null,
            'name' => $user->name,
            'email' => $user->email,
            'application_role' => $user->application_role,
        ]]);
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
