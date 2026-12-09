<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionInactivity
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! Auth::guard('web')->check()) {
            return $next($request);
        }

        $session = $request->session();
        $now = now()->timestamp;
        $lastActivity = $session->get('last_activity_at');

        if (is_numeric($lastActivity) && $now - (int) $lastActivity >= config('session.lifetime') * 60) {
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();

            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $session->put('last_activity_at', $now);

        return $next($request);
    }
}
