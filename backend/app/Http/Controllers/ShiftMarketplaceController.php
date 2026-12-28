<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\ShiftMarketplaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftMarketplaceController extends Controller
{
    public function __construct(private readonly ShiftMarketplaceService $marketplace) {}

    public function offers(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->marketplace->offers($request->user())]);
    }

    public function myOffers(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->marketplace->myOffers($request->user())]);
    }

    public function eligibleOpenSwapShifts(Request $request, string $offer): JsonResponse
    {
        $input = $request->validate([
            'candidates' => ['present', 'array', 'max:200'],
            'candidates.*.occurrence_id' => ['required', 'integer', 'min:1'],
            'candidates.*.place_id' => ['required', 'string', 'max:128'],
        ]);

        return response()->json(['data' => $this->marketplace->eligibleOpenSwapShifts($request->user(), $offer, $input['candidates'])]);
    }

    public function context(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->application_role, ['employee', 'head_nurse'], true), 403);
        $employeeId = $request->user()->application_role === 'employee'
            ? Employee::query()->where('user_id', $request->user()->id)->value('id')
            : null;

        return response()->json(['data' => ['employee_id' => $employeeId === null ? null : (int) $employeeId]]);
    }

    public function requests(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->marketplace->requests($request->user(), $request->query('view') === 'review')]);
    }

    public function show(Request $request, string $marketplaceRequest): JsonResponse
    {
        return response()->json(['data' => $this->marketplace->show($request->user(), $marketplaceRequest)]);
    }

    public function createOffer(Request $request): JsonResponse
    {
        $input = $request->validate([
            'kind' => ['required', 'in:open_swap,illness_transfer'],
            'occurrence_id' => ['required', 'integer', 'min:1'],
            'place_id' => ['required', 'string', 'max:128'],
        ]);

        return response()->json(['data' => $this->marketplace->createOffer($request->user(), $input['kind'], (int) $input['occurrence_id'], $input['place_id'])], 201);
    }

    public function propose(Request $request, string $offer): JsonResponse
    {
        $input = $request->validate([
            'occurrence_id' => ['nullable', 'integer', 'min:1'],
            'place_id' => ['nullable', 'string', 'max:128'],
        ]);
        $result = $this->marketplace->propose($request->user(), $offer, isset($input['occurrence_id']) ? (int) $input['occurrence_id'] : null, $input['place_id'] ?? null);

        return $this->result($result);
    }

    public function createRequest(Request $request): JsonResponse
    {
        $input = $request->validate([
            'kind' => ['required', 'in:named_swap,chain_swap'],
            'offer_id' => ['nullable', 'uuid'],
            'recipient_employee_id' => ['nullable', 'integer', 'min:1'],
            'legs' => ['required', 'array', 'min:2', 'max:3'],
            'legs.*.occurrence_id' => ['required', 'integer', 'min:1'],
            'legs.*.place_id' => ['required', 'string', 'max:128'],
            'legs.*.from_employee_id' => ['required', 'integer', 'min:1'],
            'legs.*.to_employee_id' => ['required', 'integer', 'min:1', 'different:legs.*.from_employee_id'],
        ]);

        return response()->json(['data' => $this->marketplace->createRequest($request->user(), $input['kind'], $input['legs'], isset($input['recipient_employee_id']) ? (int) $input['recipient_employee_id'] : null, $input['offer_id'] ?? null)], 201);
    }

    public function discoverChains(Request $request): JsonResponse
    {
        $input = $request->validate([
            'offer_id' => ['required', 'uuid'],
            'candidates' => ['present', 'array', 'max:200'],
            'candidates.*.occurrence_id' => ['required', 'integer', 'min:1'],
            'candidates.*.place_id' => ['required', 'string', 'max:128'],
        ]);

        return response()->json(['data' => $this->marketplace->discoverChains($request->user(), $input['offer_id'], $input['candidates'])]);
    }

    public function consent(Request $request, string $marketplaceRequest): JsonResponse
    {
        return $this->result($this->marketplace->consent($request->user(), $marketplaceRequest));
    }

    public function reject(Request $request, string $marketplaceRequest): JsonResponse
    {
        return $this->result($this->marketplace->reject($request->user(), $marketplaceRequest));
    }

    public function acceptProposal(Request $request, string $proposal): JsonResponse
    {
        return $this->result($this->marketplace->acceptProposal($request->user(), $proposal));
    }

    public function rejectProposal(Request $request, string $proposal): JsonResponse
    {
        return $this->result($this->marketplace->rejectProposal($request->user(), $proposal));
    }

    public function withdrawProposal(Request $request, string $proposal): JsonResponse
    {
        return $this->result($this->marketplace->withdrawProposal($request->user(), $proposal));
    }

    public function cancelOffer(Request $request, string $offer): JsonResponse
    {
        return $this->result($this->marketplace->cancelOffer($request->user(), $offer));
    }

    public function cancelRequest(Request $request, string $marketplaceRequest): JsonResponse
    {
        return $this->result($this->marketplace->cancelRequest($request->user(), $marketplaceRequest));
    }

    public function approve(Request $request, string $marketplaceRequest): JsonResponse
    {
        return $this->result($this->marketplace->approve($request->user(), $marketplaceRequest));
    }

    private function result(array $result): JsonResponse
    {
        $status = (int) ($result['http_status'] ?? 200);

        return response()->json(['data' => $result['data'] ?? $result], $status);
    }
}
