<?php

namespace App\Http\Middleware;

use App\Services\ShiftMarketplaceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RefreshMarketplaceInvalidations
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $mutating = in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $relevant = $request->is(
            'api/rosters*',
            'api/roster-inputs*',
            'api/shifts*',
            'api/employees*',
            'api/employee-qualifications*',
            'api/shift-definitions*',
            'api/hospital-closure-periods*',
        );

        if ($mutating && $relevant && $response->getStatusCode() < 400) {
            app(ShiftMarketplaceService::class)->refreshApprovedInvalidations();
        }

        return $response;
    }
}
