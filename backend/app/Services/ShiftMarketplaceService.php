<?php

namespace App\Services;

use App\Events\MarketplaceChanged;
use App\Models\Employee;
use App\Models\MonthlyRoster;
use App\Models\ShiftMarketplaceOffer;
use App\Models\ShiftMarketplaceRequest;
use App\Models\ShiftOccurrence;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ShiftMarketplaceService
{
    public function __construct(
        private readonly RosterSnapshotBuilder $snapshots,
        private readonly WholeRosterValidator $validator,
    ) {}

    /** @return array<int, array<string, mixed>> */
    public function offers(User $actor): array
    {
        $employee = $this->employeeFor($actor);
        $this->closeOffersAtCutoff();

        $offers = ShiftMarketplaceOffer::query()->with(['owner.user', 'occurrence.definition', 'occurrence.version'])
            ->where('state', 'open')->whereHas('occurrence', function ($query): void {
                $query->whereDate('roster_date', '>=', now('Europe/Bucharest')->toDateString())
                    ->whereExists(function ($publishedRoster): void {
                        $publishedRoster->selectRaw('1')->from('monthly_rosters')
                            ->join('roster_assignments', 'roster_assignments.monthly_roster_id', '=', 'monthly_rosters.id')
                            ->whereColumn('monthly_rosters.roster_month', DB::raw("DATE_TRUNC('month', shift_occurrences.roster_date)::date"))
                            ->where('monthly_rosters.status', 'published')->where('monthly_rosters.is_stale', false)
                            ->whereColumn('roster_assignments.shift_occurrence_id', 'shift_occurrences.id')
                            ->whereColumn('roster_assignments.place_key', 'shift_marketplace_offers.place_key');
                    });
            })
            ->orderBy('deadline_at')->get()
            ->reject(fn (ShiftMarketplaceOffer $offer): bool => (int) $offer->owner_employee_id === (int) $employee->id);

        return $offers->map(fn (ShiftMarketplaceOffer $offer): array => $this->offerData($offer))->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function myOffers(User $actor): array
    {
        $employee = $this->employeeFor($actor);

        return ShiftMarketplaceOffer::query()->with(['owner.user', 'occurrence.definition', 'occurrence.version'])
            ->where('owner_employee_id', $employee->id)->orderByDesc('created_at')->limit(200)->get()
            ->map(fn (ShiftMarketplaceOffer $offer): array => $this->offerData($offer))->values()->all();
    }

    /** @param array<int, array{occurrence_id: int, place_id: string}> $candidates */
    public function eligibleOpenSwapShifts(User $actor, string $offerId, array $candidates): array
    {
        $employee = $this->employeeFor($actor);
        $offer = ShiftMarketplaceOffer::query()->with('occurrence.version')->findOrFail($offerId);
        if ($offer->state !== 'open' || $offer->kind !== 'open_swap' || (int) $offer->owner_employee_id === (int) $employee->id) {
            return [];
        }
        $offeredLeg = [['occurrence_id' => (int) $offer->shift_occurrence_id, 'place_key' => (string) $offer->place_key, 'from_employee_id' => (int) $offer->owner_employee_id, 'to_employee_id' => (int) $employee->id]];
        if (! $this->candidateLegsAreValid($offeredLeg, positionEligibilityOnly: true)) {
            return [];
        }
        $eligible = [];
        foreach ($candidates as $candidate) {
            try {
                $reciprocal = $this->currentSlot((int) $candidate['occurrence_id'], $candidate['place_id']);
                if ((int) $reciprocal['assignment']->employee_id !== (int) $employee->id) {
                    continue;
                }
                $legs = [
                    ['occurrence_id' => (int) $offer->shift_occurrence_id, 'place_key' => (string) $offer->place_key, 'from_employee_id' => (int) $offer->owner_employee_id, 'to_employee_id' => (int) $employee->id],
                    ['occurrence_id' => (int) $candidate['occurrence_id'], 'place_key' => (string) $candidate['place_id'], 'from_employee_id' => (int) $employee->id, 'to_employee_id' => (int) $offer->owner_employee_id],
                ];
                if (! now('Europe/Bucharest')->lt($this->earliestStart($legs)->copy()->subHours(24))) {
                    continue;
                }
                if ($this->candidateLegsAreValid($legs)) {
                    $eligible[] = ['occurrence_id' => (int) $candidate['occurrence_id'], 'place_id' => (string) $candidate['place_id']];
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $eligible;
    }

    /** @param array<int, array{occurrence_id: int, place_id: string}> $reciprocalCandidates @return array<int, array{legs: array<int, array<string, mixed>>, explanation: string}> */
    public function discoverChains(User $actor, string $offerId, array $reciprocalCandidates): array
    {
        $employee = $this->employeeFor($actor);
        $offer = ShiftMarketplaceOffer::query()->with(['occurrence.version'])->findOrFail($offerId);
        abort_unless($offer->state === 'open' && $offer->kind === 'open_swap' && (int) $offer->owner_employee_id !== (int) $employee->id, 409, 'Oferta nu mai este disponibilă pentru schimb.');
        $offerMonth = $offer->occurrence->roster_date->format('Y-m');

        $allAssignments = MonthlyRoster::query()->where('status', 'published')->where('is_stale', false)
            ->whereDate('roster_month', $offerMonth.'-01')
            ->with(['assignments.employee.user', 'assignments.occurrence.definition', 'assignments.occurrence.version'])
            ->get()->flatMap(fn (MonthlyRoster $roster) => $roster->assignments)->filter(fn ($assignment): bool => $assignment->employee !== null && $assignment->occurrence !== null)->values();
        $firstLeg = ['occurrence_id' => (int) $offer->shift_occurrence_id, 'place_key' => (string) $offer->place_key, 'from_employee_id' => (int) $offer->owner_employee_id, 'to_employee_id' => (int) $employee->id, 'roster_date' => $offer->occurrence->roster_date->toDateString()];
        $middleSlots = [];
        $loadedSlots = [];
        foreach ($allAssignments as $assignment) {
            $loadedSlots[(int) $assignment->shift_occurrence_id.':'.(string) $assignment->place_key] = $assignment;
        }
        foreach ($reciprocalCandidates as $candidate) {
            $assignment = $loadedSlots[(int) $candidate['occurrence_id'].':'.(string) $candidate['place_id']] ?? null;
            if ($assignment !== null && $assignment->occurrence->roster_date->format('Y-m') === $offerMonth && (int) $assignment->employee_id === (int) $employee->id) {
                $middleSlots[] = ['occurrence' => $assignment->occurrence, 'assignment' => $assignment];
            }
        }
        $middleSlots = collect($middleSlots)->unique(fn (array $slot): string => $slot['occurrence']->id.':'.$slot['assignment']->place_key)->values()->all();
        $baseSnapshot = $this->buildChainSearchSnapshot($offerMonth, $allAssignments);
        $placeEligibility = $this->snapshotPlaceEligibility($baseSnapshot);
        $occurrenceStarts = [(int) $offer->shift_occurrence_id => $this->shiftStart($offer->occurrence)];
        foreach ($allAssignments as $assignment) {
            $occurrenceStarts[(int) $assignment->shift_occurrence_id] = $this->shiftStart($assignment->occurrence);
        }
        $profileStarted = hrtime(true);
        $candidatePairs = 0;
        $wholeRosterValidations = 0;
        foreach ($middleSlots as $slot) {
            $direct = [$firstLeg, ['occurrence_id' => (int) $slot['occurrence']->id, 'place_key' => (string) $slot['assignment']->place_key, 'from_employee_id' => (int) $employee->id, 'to_employee_id' => (int) $offer->owner_employee_id, 'roster_date' => $slot['occurrence']->roster_date->toDateString()]];
            if (! $this->employeeCanFillPlace($placeEligibility, (int) $employee->id, (string) $offer->place_key, $offer->occurrence->roster_date->toDateString())
                || ! $this->employeeCanFillPlace($placeEligibility, (int) $offer->owner_employee_id, (string) $slot['assignment']->place_key, $slot['occurrence']->roster_date->toDateString())) {
                continue;
            }
            try {
                $this->assertBeforeSubmissionCutoff($this->earliestStartFromMap($direct, $occurrenceStarts));
                $wholeRosterValidations++;
                if ($this->candidateLegsAreValid($direct, baseSnapshot: $baseSnapshot)) {
                    return [];
                }
            } catch (HttpException) {
                // A direct exchange that misses the submission cutoff is not an eligible alternative.
            }
        }

        $seen = [];
        foreach ($middleSlots as $middle) {
            $middleOccurrence = $middle['occurrence'];
            $secondLeg = ['occurrence_id' => (int) $middleOccurrence->id, 'place_key' => (string) $middle['assignment']->place_key, 'from_employee_id' => (int) $employee->id, 'roster_date' => $middleOccurrence->roster_date->toDateString()];
            foreach ($allAssignments as $assignment) {
                $candidatePairs++;
                $thirdEmployeeId = (int) $assignment->employee_id;
                if ($thirdEmployeeId === (int) $employee->id || $thirdEmployeeId === (int) $offer->owner_employee_id) {
                    continue;
                }
                $key = $assignment->shift_occurrence_id.':'.$assignment->place_key;
                if (isset($seen[$key])) {
                    continue;
                }
                $thirdOccurrence = $assignment->occurrence;
                $thirdLeg = ['occurrence_id' => (int) $assignment->shift_occurrence_id, 'place_key' => (string) $assignment->place_key, 'from_employee_id' => $thirdEmployeeId, 'to_employee_id' => (int) $offer->owner_employee_id, 'roster_date' => $thirdOccurrence->roster_date->toDateString()];
                $legs = [$firstLeg, $secondLeg + ['to_employee_id' => $thirdEmployeeId], $thirdLeg];
                try {
                    $this->assertBeforeSubmissionCutoff($this->earliestStartFromMap($legs, $occurrenceStarts));
                } catch (\Throwable) {
                    continue;
                }
                if (! $this->employeeCanFillPlace($placeEligibility, (int) $employee->id, (string) $assignment->place_key, $thirdOccurrence->roster_date->toDateString())
                    || ! $this->employeeCanFillPlace($placeEligibility, $thirdEmployeeId, (string) $middle['assignment']->place_key, $middleOccurrence->roster_date->toDateString())) {
                    continue;
                }
                $reason = null;
                $wholeRosterValidations++;
                if (! $this->candidateLegsAreValid($legs, reason: $reason, baseSnapshot: $baseSnapshot)) {
                    continue;
                }
                $seen[$key] = true;
                $details = [];
                foreach ($legs as $leg) {
                    $current = $this->currentSlot((int) $leg['occurrence_id'], (string) $leg['place_key']);
                    $details[] = ['occurrence_id' => (int) $leg['occurrence_id'], 'place_id' => (string) $leg['place_key'], 'from_employee_id' => (int) $leg['from_employee_id'], 'to_employee_id' => (int) $leg['to_employee_id'], 'date' => $current['occurrence']->roster_date->toDateString(), 'shift_name' => $current['occurrence']->definition->name, 'starts_local' => substr((string) $current['occurrence']->version->starts_local, 0, 8), 'ends_local' => substr((string) $current['occurrence']->version->ends_local, 0, 8)];
                }
                $this->writeChainSearchProfile(count($allAssignments), count($middleSlots), $candidatePairs, $wholeRosterValidations, $profileStarted);

                return [['legs' => $details, 'explanation' => 'Tura oferită merge la colegul care a trimis cererea; acesta cedează tura sa celui de-al treilea participant, care cedează tura lui proprietarului ofertei. Toate cele trei alocări sunt validate împreună.']];
            }
        }
        $this->writeChainSearchProfile(count($allAssignments), count($middleSlots), $candidatePairs, $wholeRosterValidations, $profileStarted);

        return [];
    }

    private function writeChainSearchProfile(int $assignments, int $middleCandidates, int $candidatePairs, int $wholeRosterValidations, int $startedAt): void
    {
        if (app()->runningUnitTests()) {
            fwrite(STDERR, 'MARKETPLACE_CHAIN_PROFILE assignments='.$assignments.' middle_candidates='.$middleCandidates.' candidate_pairs='.$candidatePairs.' whole_roster_validations='.$wholeRosterValidations.' response_ms='.round((hrtime(true) - $startedAt) / 1_000_000, 2).PHP_EOL);
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function requests(User $actor, bool $review = false): array
    {
        if ($review) {
            abort_unless($actor->application_role === 'head_nurse', 403);
        } else {
            abort_unless($actor->application_role === 'employee', 403);
        }
        $this->expireDueRequests();
        if ($review) {
            return ShiftMarketplaceRequest::query()->with(['offer', 'participants.employee.user', 'legs.occurrence.definition', 'legs.occurrence.version'])
                ->whereIn('state', ['pending_approval', 'approved', 'rejected', 'cancelled', 'expired', 'invalid'])
                ->orderByRaw("CASE WHEN state = 'pending_approval' THEN 0 ELSE 1 END")
                ->orderByDesc('submitted_at')->limit(200)->get()->map(fn (ShiftMarketplaceRequest $request): array => $this->requestData($request))->all();
        }

        $employee = $this->employeeFor($actor);

        return ShiftMarketplaceRequest::query()->with(['offer', 'participants.employee.user', 'legs.occurrence.definition', 'legs.occurrence.version'])
            ->whereHas('participants', fn ($query) => $query->where('employee_id', $employee->id))
            ->orderByDesc('submitted_at')->limit(200)->get()->map(fn (ShiftMarketplaceRequest $request): array => $this->requestData($request))->all();
    }

    /** @return array<string, mixed> */
    public function show(User $actor, string $requestId): array
    {
        abort_unless(in_array($actor->application_role, ['employee', 'head_nurse'], true), 403);
        $employee = $actor->application_role === 'employee' ? $this->employeeFor($actor) : null;
        $this->expireDueRequests();
        $request = $this->loadRequest($requestId);
        abort_unless($actor->application_role === 'head_nurse' || $request->participants()->where('employee_id', $employee?->id)->exists(), 403);

        return $this->requestData($request);
    }

    /** @return array<string, mixed> */
    public function createOffer(User $actor, string $kind, int $occurrenceId, string $placeKey): array
    {
        $employee = $this->employeeFor($actor);
        abort_unless(in_array($kind, ['open_swap', 'illness_transfer'], true), 422, 'Tipul ofertei nu este valid.');
        try {
            $offer = DB::transaction(function () use ($kind, $employee, $occurrenceId, $placeKey): ShiftMarketplaceOffer {
                $leg = ['occurrence_id' => $occurrenceId, 'place_key' => $placeKey, 'from_employee_id' => (int) $employee->id];
                $this->lockRostersForLegs([$leg]);
                $this->lockEmployees([(int) $employee->id]);
                $slot = $this->currentSlot($occurrenceId, $placeKey);
                abort_unless((int) $slot['assignment']->employee_id === (int) $employee->id, 409, 'Poți oferi numai o tură atribuită ție.');
                $start = $this->shiftStart($slot['occurrence']);
                $this->assertBeforeSubmissionCutoff($start);
                $this->closeOffersAtCutoff($occurrenceId, $placeKey);

                return ShiftMarketplaceOffer::query()->create([
                    'id' => (string) Str::uuid(), 'kind' => $kind, 'owner_employee_id' => $employee->id,
                    'shift_occurrence_id' => $occurrenceId, 'place_key' => $placeKey, 'state' => 'open',
                    'deadline_at' => $start, 'version' => 1,
                ]);
            }, 3);
        } catch (QueryException $exception) {
            if ($this->isUniqueViolation($exception)) {
                abort(409, 'Există deja o ofertă activă pentru această tură.');
            }
            throw $exception;
        }

        $this->broadcast('offer.created', [$employee->id], null, $offer->id, false, true);

        return $this->offerData($offer->load(['owner.user', 'occurrence.definition', 'occurrence.version']));
    }

    /** @param array<int, array<string, mixed>> $legs @return array<string, mixed> */
    public function createRequest(User $actor, string $kind, array $legs, ?int $recipientId = null, ?string $offerId = null): array
    {
        $owner = $this->employeeFor($actor);
        abort_unless(in_array($kind, ['named_swap', 'chain_swap'], true), 422, 'Tipul schimbului nu este valid.');
        abort_unless($offerId === null || $kind === 'chain_swap', 422, 'Doar un schimb în lanț poate rezerva o ofertă.');
        $normalized = $this->normalizeLegs($legs);
        abort_unless(count($normalized) === ($kind === 'named_swap' ? 2 : 3), 422, 'Schimbul trebuie să includă toate turele afectate.');
        abort_unless(count(array_unique(array_column($normalized, 'from_employee_id'))) === count($normalized), 422, 'Fiecare participant poate ceda o singură tură.');
        abort_unless(count(array_unique(array_column($normalized, 'to_employee_id'))) === count($normalized), 422, 'Fiecare participant poate primi o singură tură.');
        abort_unless(count(array_unique(array_column($normalized, 'place_key'))) === count($normalized), 422, 'Turele schimbului trebuie să fie diferite.');
        if ($kind === 'chain_swap') {
            $initiatorLeg = array_search((int) $owner->id, array_column($normalized, 'from_employee_id'), true);
            abort_unless($initiatorLeg !== false, 422, 'Prima tură trebuie să fie atribuită inițiatorului.');
            if ($initiatorLeg > 0) {
                $normalized = [...array_slice($normalized, $initiatorLeg), ...array_slice($normalized, 0, $initiatorLeg)];
            }
        }
        abort_unless((int) $normalized[0]['from_employee_id'] === (int) $owner->id, 422, 'Prima tură trebuie să fie atribuită inițiatorului.');
        $participants = array_values(array_unique(array_merge(array_column($normalized, 'from_employee_id'), array_column($normalized, 'to_employee_id'))));
        abort_unless(count($participants) === ($kind === 'named_swap' ? 2 : 3), 422, 'Schimbul trebuie să aibă doi sau trei participanți.');
        if ($kind === 'named_swap') {
            abort_unless($recipientId !== null && in_array($recipientId, $participants, true) && $recipientId !== $owner->id, 422, 'Alege colegul care participă la schimb.');
            abort_unless(count(array_filter($normalized, fn (array $leg): bool => (int) $leg['from_employee_id'] === $recipientId)) === 1, 422, 'Tura colegului selectat nu corespunde schimbului.');
        }
        $this->assertBeforeSubmissionCutoff($this->earliestStart($normalized));
        $this->validateCandidateLegs($normalized);

        $request = DB::transaction(function () use ($kind, $normalized, $owner, $recipientId, $participants, $offerId): ShiftMarketplaceRequest {
            $this->lockRostersForLegs($normalized);
            $offer = null;
            if ($offerId !== null) {
                $offer = ShiftMarketplaceOffer::query()->whereKey($offerId)->lockForUpdate()->firstOrFail();
                abort_unless($offer->state === 'open' && $offer->kind === 'open_swap' && (int) $offer->owner_employee_id !== (int) $owner->id, 409, 'Oferta nu mai este disponibilă pentru acest schimb în lanț.');
                $offeredLegs = array_values(array_filter($normalized, fn (array $leg): bool => (int) $leg['occurrence_id'] === (int) $offer->shift_occurrence_id && (string) $leg['place_key'] === (string) $offer->place_key));
                abort_unless(count($offeredLegs) === 1 && (int) $offeredLegs[0]['from_employee_id'] === (int) $offer->owner_employee_id && (int) $offeredLegs[0]['to_employee_id'] === (int) $owner->id, 409, 'Oferta nu corespunde lanțului propus.');
            }
            $this->lockEmployees($participants);
            $this->assertLegsStillCurrent($normalized);
            $this->validateCandidateLegs($normalized);
            $deadline = $this->earliestStart($normalized);
            $request = ShiftMarketplaceRequest::query()->create([
                'id' => (string) Str::uuid(), 'offer_id' => $offer?->id, 'kind' => $kind, 'owner_employee_id' => $owner->id,
                'proposer_employee_id' => $owner->id, 'recipient_employee_id' => $recipientId,
                'state' => $kind === 'named_swap' ? 'awaiting_recipient' : 'awaiting_participants',
                'deadline_at' => $deadline, 'submitted_at' => now(),
            ]);
            $this->persistLegs($request, $normalized);
            foreach ($participants as $participantId) {
                $role = (int) $participantId === (int) $owner->id ? 'owner' : ($kind === 'named_swap' && (int) $participantId === $recipientId ? 'recipient' : 'participant');
                DB::table('shift_marketplace_request_participants')->insert([
                    'request_id' => $request->id, 'employee_id' => $participantId, 'role' => $role,
                    'consent' => (int) $participantId === (int) $owner->id ? 'accepted' : 'pending',
                    'consented_at' => (int) $participantId === (int) $owner->id ? now() : null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($offer !== null) {
                $offer->fill(['state' => 'reserved', 'version' => $offer->version + 1])->save();
            }

            return $request;
        }, 3);

        $this->broadcast('request.created', $participants, $request->id, $offerId);

        return $this->requestData($this->loadRequest($request->id));
    }

    /** @return array<string, mixed> */
    public function propose(User $actor, string $offerId, ?int $occurrenceId, ?string $placeKey): array
    {
        $proposer = $this->employeeFor($actor);

        return DB::transaction(function () use ($offerId, $proposer, $occurrenceId, $placeKey): array {
            $snapshot = ShiftMarketplaceOffer::query()->whereKey($offerId)->firstOrFail();
            if ($snapshot->state !== 'open') {
                abort(409, 'Oferta nu mai este disponibilă.');
            }
            abort_unless((int) $snapshot->owner_employee_id !== (int) $proposer->id, 403, 'Nu poți răspunde la propria ofertă.');
            $legs = [['occurrence_id' => (int) $snapshot->shift_occurrence_id, 'place_key' => (string) $snapshot->place_key, 'from_employee_id' => (int) $snapshot->owner_employee_id, 'to_employee_id' => (int) $proposer->id]];
            if ($snapshot->kind === 'open_swap') {
                abort_unless($occurrenceId !== null && $placeKey !== null, 422, 'Alege tura pe care o oferi în schimb.');
                $legs[] = ['occurrence_id' => $occurrenceId, 'place_key' => $placeKey, 'from_employee_id' => (int) $proposer->id, 'to_employee_id' => (int) $snapshot->owner_employee_id];
            } else {
                abort_unless($occurrenceId === null && $placeKey === null, 422, 'Transferul pentru boală nu include o tură reciprocă.');
            }
            $this->lockRostersForLegs($legs);
            $offer = ShiftMarketplaceOffer::query()->whereKey($offerId)->lockForUpdate()->firstOrFail();
            abort_unless($offer->state === 'open' && (int) $offer->version === (int) $snapshot->version, 409, 'Oferta nu mai este disponibilă.');
            $offerSlot = $this->currentSlot((int) $offer->shift_occurrence_id, (string) $offer->place_key);
            if (now('Europe/Bucharest')->greaterThanOrEqualTo($this->shiftStart($offerSlot['occurrence'])->subHours(24))) {
                $offer->fill(['state' => 'closed', 'version' => $offer->version + 1])->save();

                return ['http_status' => 409, 'data' => $this->offerData($offer->load(['owner.user', 'occurrence.definition', 'occurrence.version']))];
            }
            $deadline = $this->earliestStart($legs);
            $this->assertBeforeSubmissionCutoff($deadline);
            if ($offer->kind === 'open_swap') {
                $slot = $this->currentSlot((int) $occurrenceId, (string) $placeKey);
                abort_unless((int) $slot['assignment']->employee_id === (int) $proposer->id, 409, 'Poți propune numai o tură atribuită ție.');
            }
            $this->lockEmployees([(int) $offer->owner_employee_id, (int) $proposer->id]);
            $this->assertLegsStillCurrent($legs);
            $this->validateCandidateLegs($legs);
            $request = ShiftMarketplaceRequest::query()->create([
                'id' => (string) Str::uuid(), 'offer_id' => $offer->id, 'kind' => $offer->kind,
                'owner_employee_id' => $offer->owner_employee_id, 'proposer_employee_id' => $proposer->id,
                'state' => 'awaiting_owner', 'deadline_at' => $deadline, 'submitted_at' => now(),
            ]);
            $this->persistLegs($request, $legs);
            DB::table('shift_marketplace_request_participants')->insert([
                ['request_id' => $request->id, 'employee_id' => $offer->owner_employee_id, 'role' => 'owner', 'consent' => 'pending', 'consented_at' => null, 'created_at' => now(), 'updated_at' => now()],
                ['request_id' => $request->id, 'employee_id' => $proposer->id, 'role' => 'proposer', 'consent' => 'accepted', 'consented_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ]);
            $offer->fill(['state' => 'reserved', 'version' => $offer->version + 1])->save();
            $this->broadcast('proposal.created', [$offer->owner_employee_id, $proposer->id], $request->id, $offer->id);

            return ['http_status' => 201, 'data' => $this->requestData($this->loadRequest($request->id))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function consent(User $actor, string $requestId): array
    {
        $employee = $this->employeeFor($actor);

        return DB::transaction(function () use ($employee, $requestId): array {
            $request = $this->loadRequestWithOfferLock($requestId);
            if ($this->expireIfDue($request)) {
                return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($requestId))];
            }
            abort_unless(in_array($request->state, ['awaiting_recipient', 'awaiting_participants'], true), 409, 'Solicitarea nu mai așteaptă acordul tău.');
            $participant = $request->participants()->where('employee_id', $employee->id)->lockForUpdate()->firstOrFail();
            abort_if($participant->consent === 'accepted', 409, 'Acordul tău este deja înregistrat.');
            DB::table('shift_marketplace_request_participants')->where('request_id', $request->id)->where('employee_id', $employee->id)
                ->update(['consent' => 'accepted', 'consented_at' => now(), 'updated_at' => now()]);
            $readyForReview = $request->state === 'awaiting_recipient' || ! $request->participants()->where('consent', 'pending')->exists();
            if ($readyForReview) {
                $request->fill(['state' => 'pending_approval', 'version' => $request->version + 1])->save();
            }
            $this->broadcast($readyForReview ? 'request.pending_approval' : 'request.consent', $this->participantIds($request), $request->id);

            return ['http_status' => 200, 'data' => $this->requestData($this->loadRequest($requestId))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function reject(User $actor, string $requestId): array
    {
        return DB::transaction(function () use ($actor, $requestId): array {
            $request = $this->loadRequestWithOfferLock($requestId);
            if ($this->expireIfDue($request)) {
                return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($requestId))];
            }
            $employee = $actor->application_role === 'employee' ? $this->employeeFor($actor) : null;
            $isParticipant = $employee !== null && $request->participants()->where('employee_id', $employee->id)->exists();
            $isRecipient = $isParticipant && ((int) $request->recipient_employee_id === (int) $employee->id || $request->state === 'awaiting_participants');
            $isNurse = $actor->application_role === 'head_nurse';
            abort_unless(($isRecipient && in_array($request->state, ['awaiting_recipient', 'awaiting_participants'], true)) || ($isNurse && $request->state === 'pending_approval'), 403, 'Nu ai permisiunea să respingi această solicitare.');
            $request->fill(['state' => 'rejected', 'decided_at' => now(), 'decided_by_user_id' => $actor->id, 'version' => $request->version + 1])->save();
            if ($request->offer_id !== null) {
                $request->offer()->lockForUpdate()->first()?->fill(['state' => 'closed', 'version' => $request->offer->version + 1])->save();
            }
            $this->broadcast('request.rejected', $this->participantIds($request), $request->id);

            return ['http_status' => 200, 'data' => $this->requestData($this->loadRequest($requestId))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function acceptProposal(User $actor, string $requestId): array
    {
        $owner = $this->employeeFor($actor);

        return DB::transaction(function () use ($owner, $requestId): array {
            $request = $this->loadRequestWithOfferLock($requestId);
            if ($this->expireIfDue($request)) {
                return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($requestId))];
            }
            abort_unless($request->offer_id !== null && (int) $request->owner_employee_id === (int) $owner->id && $request->state === 'awaiting_owner', 403, 'Nu poți accepta această propunere.');
            $request->participants()->where('employee_id', $owner->id)->update(['consent' => 'accepted', 'consented_at' => now(), 'updated_at' => now()]);
            $request->fill(['state' => 'pending_approval', 'version' => $request->version + 1])->save();
            $this->broadcast('request.pending_approval', $this->participantIds($request), $request->id);

            return ['http_status' => 200, 'data' => $this->requestData($this->loadRequest($requestId))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function rejectProposal(User $actor, string $requestId): array
    {
        $owner = $this->employeeFor($actor);

        return DB::transaction(function () use ($owner, $requestId): array {
            $request = $this->loadRequestWithOfferLock($requestId);
            if ($this->expireIfDue($request)) {
                return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($requestId))];
            }
            abort_unless($request->offer_id !== null && (int) $request->owner_employee_id === (int) $owner->id && $request->state === 'awaiting_owner', 403, 'Nu poți respinge această propunere.');
            $request->fill(['state' => 'rejected', 'decided_at' => now(), 'decided_by_user_id' => $actor->id, 'version' => $request->version + 1])->save();
            $this->closeOfferAfterProposalDecision($request);
            $this->broadcast('proposal.rejected', $this->participantIds($request), $request->id, $request->offer_id);

            return ['http_status' => 200, 'data' => $this->requestData($this->loadRequest($requestId))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function withdrawProposal(User $actor, string $requestId): array
    {
        $proposer = $this->employeeFor($actor);

        return DB::transaction(function () use ($proposer, $requestId, $actor): array {
            $request = $this->loadRequestWithOfferLock($requestId);
            if ($this->expireIfDue($request)) {
                return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($requestId))];
            }
            abort_unless($request->offer_id !== null && (int) $request->proposer_employee_id === (int) $proposer->id && $request->state === 'awaiting_owner', 403, 'Nu poți retrage această propunere.');
            $request->fill(['state' => 'withdrawn', 'decided_at' => now(), 'decided_by_user_id' => $actor->id, 'version' => $request->version + 1])->save();
            $this->closeOfferAfterProposalDecision($request);
            $this->broadcast('proposal.withdrawn', $this->participantIds($request), $request->id, $request->offer_id);

            return ['http_status' => 200, 'data' => $this->requestData($this->loadRequest($requestId))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function cancelOffer(User $actor, string $offerId): array
    {
        $owner = $this->employeeFor($actor);

        return DB::transaction(function () use ($owner, $offerId, $actor): array {
            $offer = ShiftMarketplaceOffer::query()->whereKey($offerId)->lockForUpdate()->firstOrFail();
            abort_unless((int) $offer->owner_employee_id === (int) $owner->id, 403, 'Nu poți anula oferta altui coleg.');
            abort_unless(in_array($offer->state, ['open', 'reserved'], true), 409, 'Oferta este deja închisă.');
            $offer->fill(['state' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_user_id' => $actor->id, 'version' => $offer->version + 1])->save();
            $requests = $offer->requests()->whereIn('state', ['awaiting_owner', 'awaiting_participants', 'pending_approval'])->get();
            foreach ($requests as $request) {
                $request->fill(['state' => 'cancelled', 'decided_at' => now(), 'decided_by_user_id' => $actor->id, 'version' => $request->version + 1])->save();
                $this->broadcast('request.cancelled', $this->participantIds($request), $request->id, $offer->id);
            }
            $this->broadcast('offer.cancelled', [$owner->id], null, $offer->id);

            return ['http_status' => 200, 'data' => $this->offerData($offer->load(['owner.user', 'occurrence.definition', 'occurrence.version']))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function cancelRequest(User $actor, string $requestId): array
    {
        $employee = $this->employeeFor($actor);

        return DB::transaction(function () use ($employee, $requestId, $actor): array {
            $request = $this->loadRequestWithOfferLock($requestId);
            if ($this->expireIfDue($request)) {
                return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($requestId))];
            }
            $participant = $request->participants()->where('employee_id', $employee->id)->exists();
            $isChain = $request->kind === 'chain_swap';
            $canCancel = $request->state === 'pending_approval' || ($isChain && in_array($request->state, ['awaiting_participants'], true));
            abort_unless($participant && $canCancel, 403, 'Nu poți anula această solicitare.');
            $request->fill(['state' => 'cancelled', 'decided_at' => now(), 'decided_by_user_id' => $actor->id, 'version' => $request->version + 1])->save();
            if ($request->offer_id !== null) {
                $offer = $request->offer()->lockForUpdate()->first();
                $offer?->fill(['state' => 'closed', 'version' => $offer->version + 1])->save();
            }
            $this->broadcast('request.cancelled', $this->participantIds($request), $request->id, $request->offer_id);

            return ['http_status' => 200, 'data' => $this->requestData($this->loadRequest($requestId))];
        }, 3);
    }

    /** @return array<string, mixed> */
    public function approve(User $actor, string $requestId): array
    {
        abort_unless($actor->application_role === 'head_nurse', 403);

        return DB::transaction(function () use ($actor, $requestId): array {
            $snapshot = $this->loadRequest($requestId);
            abort_unless($snapshot->state === 'pending_approval', 409, 'Solicitarea trebuie acceptată de toți participanții înainte de aprobare.');
            $legs = $snapshot->legs->map(fn ($leg): array => [
                'occurrence_id' => (int) $leg->shift_occurrence_id, 'place_key' => (string) $leg->place_key,
                'from_employee_id' => (int) $leg->from_employee_id, 'to_employee_id' => (int) $leg->to_employee_id,
                'roster_date' => $leg->occurrence->roster_date->toDateString(),
            ])->all();
            $participants = $this->participantIds($snapshot);
            foreach (collect($legs)->map(fn (array $leg): string => substr($leg['roster_date'], 0, 7))->unique()->sort() as $month) {
                app(PayrollReportService::class)->assertSourcesWritable($month);
            }
            try {
                $rosters = $this->lockRostersForLegs($legs);
            } catch (HttpException) {
                $request = $this->loadRequestWithOfferLock($requestId);
                abort_unless($request->state === 'pending_approval', 409, 'Solicitarea s-a schimbat înainte de aprobare.');

                return $this->closeInvalidRequest($request, $actor, $participants);
            }
            $request = $this->loadRequestWithOfferLock($requestId);
            abort_unless($request->state === 'pending_approval' && (int) $request->version === (int) $snapshot->version, 409, 'Solicitarea s-a schimbat înainte de aprobare.');
            if ($this->expireIfDue($request)) {
                return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($requestId))];
            }
            $participants = $this->participantIds($request);
            $this->lockEmployees($participants);
            $invalidationReason = null;
            if (! $this->legsStillCurrent($legs)) {
                $invalidationReason = 'Una dintre alocările publicate s-a schimbat după trimiterea solicitării.';
            } elseif (! $this->candidateLegsAreValid($legs, reason: $invalidationReason)) {
                $invalidationReason ??= 'Schimbul nu mai respectă regulile actuale ale graficului.';
            }
            if ($invalidationReason !== null) {
                return $this->closeInvalidRequest($request, $actor, $participants, $invalidationReason);
            }
            foreach ($legs as $leg) {
                $month = substr($leg['roster_date'], 0, 7);
                $roster = $rosters[$month];
                $assignment = $roster->assignments()->where('shift_occurrence_id', $leg['occurrence_id'])->where('place_key', $leg['place_key'])->lockForUpdate()->firstOrFail();
                DB::table('roster_assignment_history')->insert([
                    'monthly_roster_id' => $roster->id, 'shift_occurrence_id' => $leg['occurrence_id'], 'place_key' => $leg['place_key'],
                    'previous_employee_id' => $assignment->employee_id, 'current_employee_id' => $leg['to_employee_id'],
                    'changed_by_user_id' => $actor->id, 'source' => 'manual', 'reason' => 'Aprobare schimb prin piața turelor', 'created_at' => now(),
                ]);
                $assignment->fill(['employee_id' => $leg['to_employee_id'], 'source' => 'manual'])->save();
            }
            foreach ($rosters as $roster) {
                $roster->increment('version');
            }
            $request->fill(['state' => 'approved', 'decided_at' => now(), 'decided_by_user_id' => $actor->id, 'version' => $request->version + 1])->save();
            if ($request->offer_id !== null) {
                $offer = $request->offer()->lockForUpdate()->first();
                $offer?->fill(['state' => 'closed', 'version' => $offer->version + 1])->save();
            }
            $this->broadcast('request.approved', $participants, $request->id, $request->offer_id, true);

            return ['http_status' => 200, 'data' => $this->requestData($this->loadRequest($requestId))];
        }, 3);
    }

    private function employeeFor(User $user): Employee
    {
        abort_unless($user->application_role === 'employee', 403, 'Acces permis angajaților.');

        return Employee::query()->where('user_id', $user->id)->firstOrFail();
    }

    private function loadRequest(string $id, bool $lock = false): ShiftMarketplaceRequest
    {
        $query = ShiftMarketplaceRequest::query()->with(['offer', 'participants.employee.user', 'legs.occurrence.definition', 'legs.occurrence.version'])->whereKey($id);

        return $lock ? $query->lockForUpdate()->firstOrFail() : $query->firstOrFail();
    }

    private function loadRequestWithOfferLock(string $id): ShiftMarketplaceRequest
    {
        $offerId = ShiftMarketplaceRequest::query()->whereKey($id)->value('offer_id');
        if ($offerId !== null) {
            ShiftMarketplaceOffer::query()->whereKey($offerId)->lockForUpdate()->firstOrFail();
        }

        return $this->loadRequest($id, true);
    }

    private function currentSlot(int $occurrenceId, string $placeKey): array
    {
        $occurrence = ShiftOccurrence::query()->with(['version', 'definition'])->findOrFail($occurrenceId);
        abort_unless($occurrence->status === 'published', 409, 'Solicitările pot viza numai ture publicate.');
        $month = substr($occurrence->roster_date->toDateString(), 0, 7);
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->where('status', 'published')->where('is_stale', false)->first();
        abort_if($roster === null, 409, 'Graficul publicat nu mai este disponibil.');
        $assignment = $roster->assignments()->where('shift_occurrence_id', $occurrenceId)->where('place_key', $placeKey)->first();
        abort_if($assignment === null || $assignment->employee_id === null, 409, 'Tura nu mai este atribuită.');

        return compact('occurrence', 'roster', 'assignment');
    }

    /** @param array<int, array<string, mixed>> $legs @return array<int, array<string, mixed>> */
    private function normalizeLegs(array $legs): array
    {
        $normalized = [];
        foreach (array_values($legs) as $index => $leg) {
            abort_unless(isset($leg['occurrence_id'], $leg['place_id'], $leg['from_employee_id'], $leg['to_employee_id']), 422, 'Lipsește o tură sau un participant din schimb.');
            $slot = $this->currentSlot((int) $leg['occurrence_id'], (string) $leg['place_id']);
            abort_unless((int) $slot['assignment']->employee_id === (int) $leg['from_employee_id'], 409, 'Atribuirea turei s-a schimbat.');
            $normalized[] = [
                'leg_number' => $index + 1, 'occurrence_id' => (int) $leg['occurrence_id'], 'place_key' => (string) $leg['place_id'],
                'from_employee_id' => (int) $leg['from_employee_id'], 'to_employee_id' => (int) $leg['to_employee_id'],
                'roster_date' => $slot['occurrence']->roster_date->toDateString(),
            ];
        }

        return $normalized;
    }

    private function assertBeforeSubmissionCutoff(Carbon $earliestStart): void
    {
        abort_unless(now('Europe/Bucharest')->lt($earliestStart->copy()->subHours(24)), 409, 'Solicitarea trebuie trimisă cu cel puțin 24 de ore înaintea primei ture.');
    }

    /** @param array<int, array<string, mixed>> $legs */
    private function earliestStart(array $legs): Carbon
    {
        return collect($legs)->map(function (array $leg): Carbon {
            $occurrence = ShiftOccurrence::query()->with('version')->findOrFail($leg['occurrence_id']);

            return $this->shiftStart($occurrence);
        })->sortBy(fn (Carbon $date): int => $date->getTimestamp())->first();
    }

    private function shiftStart(ShiftOccurrence $occurrence): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d H:i:s', $occurrence->roster_date->toDateString().' '.substr((string) $occurrence->version->starts_local, 0, 8), 'Europe/Bucharest');
    }

    /** @param array<int, array<string, mixed>> $legs */
    private function validateCandidateLegs(array $legs): void
    {
        abort_unless($this->candidateLegsAreValid($legs), 409, 'Schimbul propus nu respectă regulile actuale ale graficului.');
    }

    /** @param array<int, array<string, mixed>> $legs */
    private function candidateLegsAreValid(array $legs, bool $positionEligibilityOnly = false, ?string &$reason = null, ?array $baseSnapshot = null): bool
    {
        try {
            if ($baseSnapshot !== null) {
                return $this->candidateLegsAreValidAgainstSnapshot($baseSnapshot, $legs, $positionEligibilityOnly, $reason);
            }
            $occurrenceIds = collect($legs)->pluck('occurrence_id')->unique()->values();
            $occurrenceDates = ShiftOccurrence::query()->whereIn('id', $occurrenceIds)->pluck('roster_date', 'id')->map(fn ($date): string => Carbon::parse($date)->toDateString());
            if ($occurrenceDates->count() !== $occurrenceIds->count()) {
                return false;
            }
            $months = collect($legs)->map(fn (array $leg): string => substr($leg['roster_date'] ?? $occurrenceDates->get($leg['occurrence_id']), 0, 7))->unique()->values();
            if ($months->count() !== 1) {
                return false;
            }
            $candidateByMonth = [];
            foreach ($months as $month) {
                $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->where('status', 'published')->where('is_stale', false)->first();
                if ($roster === null) {
                    $reason = 'Graficul publicat pentru una dintre lunile afectate nu mai este disponibil.';

                    return false;
                }
                $candidateByMonth[$month] = $roster->assignments()->get()->mapWithKeys(fn ($row): array => [(string) $row->place_key => $row->employee_id === null ? null : (int) $row->employee_id])->all();
            }
            foreach ($legs as $leg) {
                $date = $leg['roster_date'] ?? $occurrenceDates->get($leg['occurrence_id']);
                $candidateByMonth[substr($date, 0, 7)][(string) $leg['place_key']] = (int) $leg['to_employee_id'];
            }
            foreach ($candidateByMonth as $month => $assignmentsByPlace) {
                $assignments = collect($assignmentsByPlace)->filter()->map(fn ($employeeId, $placeId): array => ['place_id' => (string) $placeId, 'employee_id' => (int) $employeeId])->values()->all();
                $boundary = [
                    'before' => $this->boundarySide(Carbon::createFromFormat('!Y-m', $month)->subMonth()->format('Y-m'), $candidateByMonth),
                    'after' => $this->boundarySide(Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m'), $candidateByMonth),
                ];
                $snapshot = $this->snapshots->build($month, $assignments, $boundary, createMissingOccurrences: false);
                $result = $this->validator->validate($snapshot);
                $participantIds = collect($legs)->flatMap(fn (array $leg): array => [(int) $leg['from_employee_id'], (int) $leg['to_employee_id']])->unique();
                $affectedPlaceIds = collect($legs)->map(fn (array $leg): string => (string) $leg['place_key'])->all();
                $affectedOccurrenceIds = collect($legs)->map(fn (array $leg): string => (string) $leg['occurrence_id'])->all();
                $coverageOnly = [RosterRuleCode::PLACE_ID_DUPLICATE, RosterRuleCode::PLACE_UNFILLED, RosterRuleCode::PLACE_COUNT_MISMATCH, RosterRuleCode::STAFFING_OVERAGE];
                $positionCodes = [RosterRuleCode::ROLE_MISMATCH, RosterRuleCode::QUALIFICATION_MISSING, RosterRuleCode::DESIGNATED_EMPLOYEE_REQUIRED, RosterRuleCode::HARD_MARK];
                $findings = array_values(array_filter($result->hardViolations, function (RosterFinding $finding) use ($coverageOnly, $positionCodes, $positionEligibilityOnly, $affectedPlaceIds, $participantIds, $affectedOccurrenceIds): bool {
                    if (in_array($finding->code, $coverageOnly, true)) {
                        return false;
                    }
                    if ($positionEligibilityOnly) {
                        return $finding->placeId !== null && in_array($finding->placeId, $affectedPlaceIds, true) && in_array($finding->code, $positionCodes, true);
                    }

                    return $participantIds->contains($finding->employeeId)
                        || ($finding->placeId !== null && in_array($finding->placeId, $affectedPlaceIds, true))
                        || ($finding->employeeId === null && $finding->placeId === null && $finding->occurrenceId !== null && in_array($finding->occurrenceId, $affectedOccurrenceIds, true));
                }));
                if ($findings !== []) {
                    $reason = $this->findingMessage($findings[0]->code);

                    return false;
                }
            }

            return true;
        } catch (\Throwable) {
            $reason = 'Graficul sau eligibilitatea nu au putut fi verificate. Reîncărcați datele și solicitați o nouă verificare.';

            return false;
        }
    }

    /** @param Collection<int, mixed> $assignments @return array<string, mixed> */
    private function buildChainSearchSnapshot(string $month, $assignments): array
    {
        $candidateByMonth = [$month => []];
        foreach ($assignments as $assignment) {
            $candidateByMonth[$month][(string) $assignment->place_key] = (int) $assignment->employee_id;
        }
        $preserved = collect($candidateByMonth[$month])->map(fn (int $employeeId, string $placeId): array => ['place_id' => $placeId, 'employee_id' => $employeeId])->values()->all();
        $boundary = [
            'before' => $this->boundarySide(Carbon::createFromFormat('!Y-m', $month)->subMonth()->format('Y-m'), $candidateByMonth),
            'after' => $this->boundarySide(Carbon::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m'), $candidateByMonth),
        ];

        return $this->snapshots->build($month, $preserved, $boundary, createMissingOccurrences: false);
    }

    /** @param array<string, mixed> $snapshot @return array{places: array<string, array{roles: array<int, string>, qualifications: array<int, string>}>, employees: array<string, array{role: string, qualifications: array<int, string>}>} */
    private function snapshotPlaceEligibility(array $snapshot): array
    {
        $places = [];
        $employees = [];
        foreach ($snapshot['employees'] as $employee) {
            $employees[(string) $employee['employee_id']] = [
                'role' => (string) $employee['professional_role_code'], 'qualifications' => $employee['qualification_codes'] ?? [],
                'hard_dates' => collect($employee['planning_marks'] ?? [])->whereIn('mark', ['C', 'L', 'E'])->pluck('date')->all(),
            ];
        }
        foreach ($snapshot['occurrences'] as $occurrence) {
            foreach ($occurrence['staffing_places'] as $place) {
                $places[(string) $place['place_id']] = [
                    'roles' => $place['eligible_role_codes'] ?? [],
                    'qualifications' => $place['required_qualification_codes'] ?? [],
                ];
            }
        }

        return ['places' => $places, 'employees' => $employees];
    }

    /** @param array<int, array<string, mixed>> $legs @param array<int, Carbon> $occurrenceStarts */
    private function earliestStartFromMap(array $legs, array $occurrenceStarts): Carbon
    {
        return collect($legs)->map(fn (array $leg): Carbon => $occurrenceStarts[(int) $leg['occurrence_id']])->sortBy(fn (Carbon $date): int => $date->getTimestamp())->first();
    }

    /** @param array{places: array<string, array{roles: array<int, string>, qualifications: array<int, string>}>, employees: array<string, array{role: string, qualifications: array<int, string>, hard_dates: array<int, string>}>} $eligibility */
    private function employeeCanFillPlace(array $eligibility, int $employeeId, string $placeId, string $date): bool
    {
        $place = $eligibility['places'][$placeId] ?? null;
        $employee = $eligibility['employees'][(string) $employeeId] ?? null;
        if ($place === null || $employee === null || $employee['role'] === 'medic-sef' || ! in_array($employee['role'], $place['roles'], true) || in_array($date, $employee['hard_dates'], true)) {
            return false;
        }

        return array_diff($place['qualifications'], $employee['qualifications']) === [];
    }

    /** @param array<string, mixed> $baseSnapshot @param array<int, array<string, mixed>> $legs */
    private function candidateLegsAreValidAgainstSnapshot(array $baseSnapshot, array $legs, bool $positionEligibilityOnly, ?string &$reason): bool
    {
        $snapshot = $baseSnapshot;
        $months = collect($legs)->map(fn (array $leg): string => substr((string) $leg['roster_date'], 0, 7))->unique();
        if ($months->count() !== 1) {
            return false;
        }
        $participantIds = collect($legs)->flatMap(fn (array $leg): array => [(int) $leg['from_employee_id'], (int) $leg['to_employee_id']])->unique();
        $affectedPlaceIds = collect($legs)->map(fn (array $leg): string => (string) $leg['place_key'])->all();
        $affectedOccurrenceIds = collect($legs)->map(fn (array $leg): string => (string) $leg['occurrence_id'])->all();
        foreach ($legs as $leg) {
            $updated = false;
            foreach ($snapshot['occurrences'] as &$occurrence) {
                if ((string) $occurrence['occurrence_id'] !== (string) $leg['occurrence_id']) {
                    continue;
                }
                foreach ($occurrence['staffing_places'] as &$place) {
                    if ((string) $place['place_id'] !== (string) $leg['place_key']) {
                        continue;
                    }
                    $place['assigned_employee_id'] = (int) $leg['to_employee_id'];
                    $updated = true;
                    break;
                }
                unset($place);
                if ($updated) {
                    break;
                }
            }
            unset($occurrence);
            if (! $updated) {
                return false;
            }
        }
        $result = $this->validator->validate($snapshot);

        return $this->candidateFindingsAreValid($result, $legs, $positionEligibilityOnly, $participantIds, $affectedPlaceIds, $affectedOccurrenceIds, $reason);
    }

    /** @param array<int, array<string, mixed>> $legs @param array<int, mixed> $participantIds @param array<int, string> $affectedPlaceIds @param array<int, string> $affectedOccurrenceIds */
    private function candidateFindingsAreValid(RosterValidationResult $result, array $legs, bool $positionEligibilityOnly, $participantIds, array $affectedPlaceIds, array $affectedOccurrenceIds, ?string &$reason): bool
    {
        $coverageOnly = [RosterRuleCode::PLACE_ID_DUPLICATE, RosterRuleCode::PLACE_UNFILLED, RosterRuleCode::PLACE_COUNT_MISMATCH, RosterRuleCode::STAFFING_OVERAGE];
        $positionCodes = [RosterRuleCode::ROLE_MISMATCH, RosterRuleCode::QUALIFICATION_MISSING, RosterRuleCode::DESIGNATED_EMPLOYEE_REQUIRED, RosterRuleCode::HARD_MARK];
        $findings = array_values(array_filter($result->hardViolations, function (RosterFinding $finding) use ($coverageOnly, $positionCodes, $positionEligibilityOnly, $affectedPlaceIds, $participantIds, $affectedOccurrenceIds): bool {
            if (in_array($finding->code, $coverageOnly, true)) {
                return false;
            }
            if ($positionEligibilityOnly) {
                return $finding->placeId !== null && in_array($finding->placeId, $affectedPlaceIds, true) && in_array($finding->code, $positionCodes, true);
            }

            return $participantIds->contains($finding->employeeId) || ($finding->placeId !== null && in_array($finding->placeId, $affectedPlaceIds, true))
                || ($finding->employeeId === null && $finding->placeId === null && $finding->occurrenceId !== null && in_array($finding->occurrenceId, $affectedOccurrenceIds, true));
        }));
        if ($findings === []) {
            return true;
        }
        $reason = $this->findingMessage($findings[0]->code);

        return false;
    }

    private function findingMessage(string $code): string
    {
        return match ($code) {
            'assignment.role_mismatch' => 'Un participant nu are rolul profesional necesar pentru tura primită.',
            'assignment.qualification_missing' => 'Un participant nu are calificarea necesară pentru tura primită.',
            'planning.hard_mark' => 'Disponibilitatea unui participant s-a schimbat și exclude una dintre ture.',
            'assignment.same_roster_date' => 'Un participant ar lucra două ture în aceeași zi.',
            'assignment.overlap' => 'Turele unui participant se suprapun.',
            'rest.minimum_interval', 'rest.after_five_days', 'rest.consecutive_workdays' => 'Schimbul ar încălca regulile de repaus sau zile consecutive.',
            'hours.weekly_cap' => 'Schimbul ar depăși limita săptămânală de ore.',
            'hours.monthly_cap' => 'Schimbul ar depăși limita lunară de ore.',
            default => 'Schimbul nu respectă o regulă de eligibilitate, programare sau acoperire a turei.',
        };
    }

    /** @param array<string, array<string, int|null>> $candidateByMonth @return array{state: string, assignments: array<int, array<string, mixed>>} */
    private function boundarySide(string $month, array $candidateByMonth): array
    {
        $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->first();
        if ($roster === null || $roster->status === 'empty' || $roster->is_stale) {
            return ['state' => 'unavailable', 'assignments' => []];
        }
        $rows = $roster->assignments()->with('occurrence.version')->whereNotNull('employee_id')->get();
        $assignments = [];
        foreach ($rows as $assignment) {
            $occurrence = $assignment->occurrence;
            $version = $occurrence->version;
            $date = $occurrence->roster_date->toDateString();
            $start = $this->shiftStart($occurrence);
            $end = Carbon::createFromFormat('!Y-m-d H:i:s', ($version->ends_next_day ? $start->copy()->addDay()->toDateString() : $date).' '.substr((string) $version->ends_local, 0, 8), 'Europe/Bucharest');
            $employeeId = $candidateByMonth[$month][$assignment->place_key] ?? $assignment->employee_id;
            if ($employeeId === null) {
                continue;
            }
            $assignments[] = [
                'employee_id' => (int) $employeeId, 'occurrence_id' => (int) $occurrence->id, 'roster_date' => $date,
                'starts_at' => $start->toIso8601String(), 'ends_at' => $end->toIso8601String(),
                'configured_duration_hours' => $version->day_class === 'weekday' ? 8 : 12, 'is_night' => (bool) $version->is_night,
                'scheduled_start_local' => $start->format('Y-m-d\TH:i:s'), 'scheduled_end_local' => $end->format('Y-m-d\TH:i:s'),
                'place_id' => (string) $assignment->place_key,
            ];
        }

        return ['state' => 'complete', 'assignments' => $assignments];
    }

    /** @param array<int, array<string, mixed>> $legs @return array<string, MonthlyRoster> */
    private function lockRostersForLegs(array $legs): array
    {
        $months = collect($legs)->map(fn (array $leg): string => substr($leg['roster_date'] ?? ShiftOccurrence::query()->findOrFail($leg['occurrence_id'])->roster_date->toDateString(), 0, 7))->unique()->sort()->values();
        $rosters = [];
        foreach ($months as $month) {
            $roster = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->lockForUpdate()->first();
            abort_unless($roster !== null && $roster->status === 'published' && ! $roster->is_stale, 409, 'Graficul s-a schimbat sau nu mai este publicat.');
            $rosters[$month] = $roster;
        }

        return $rosters;
    }

    /** @param array<int, int> $employeeIds */
    private function lockEmployees(array $employeeIds): void
    {
        DB::table('employees')->whereIn('id', $employeeIds)->orderBy('id')->lockForUpdate()->get();
    }

    /** @param array<int, array<string, mixed>> $legs */
    private function assertLegsStillCurrent(array $legs): void
    {
        foreach ($legs as $leg) {
            $slot = $this->currentSlot((int) $leg['occurrence_id'], (string) $leg['place_key']);
            abort_unless((int) $slot['assignment']->employee_id === (int) $leg['from_employee_id'], 409, 'Atribuirea unei ture s-a schimbat.');
            abort_if($this->shiftStart($slot['occurrence'])->lte(now('Europe/Bucharest')), 409, 'Una dintre ture a început.');
        }
    }

    /** @param array<int, array<string, mixed>> $legs */
    private function legsStillCurrent(array $legs): bool
    {
        foreach ($legs as $leg) {
            $month = substr($leg['roster_date'], 0, 7);
            $current = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->first()
                ?->assignments()->where('shift_occurrence_id', $leg['occurrence_id'])->where('place_key', $leg['place_key'])->value('employee_id');
            if ((int) $current !== (int) $leg['from_employee_id']) {
                return false;
            }
        }

        return true;
    }

    /** @param array<int, int> $participants @return array<string, mixed> */
    private function closeInvalidRequest(ShiftMarketplaceRequest $request, User $actor, array $participants, string $reason = 'Solicitarea nu mai respectă regulile actuale ale graficului.'): array
    {
        $request->fill(['state' => 'invalid', 'invalidation_reason' => $reason, 'decided_at' => now(), 'decided_by_user_id' => $actor->id, 'version' => $request->version + 1])->save();
        if ($request->offer_id !== null) {
            $offer = $request->offer()->lockForUpdate()->first();
            $offer?->fill(['state' => 'closed', 'version' => $offer->version + 1])->save();
        }
        $this->broadcast('request.invalid', $participants, $request->id, $request->offer_id);

        return ['http_status' => 409, 'data' => $this->requestData($this->loadRequest($request->id))];
    }

    /** @param array<int, array<string, mixed>> $legs */
    private function persistLegs(ShiftMarketplaceRequest $request, array $legs): void
    {
        foreach ($legs as $index => $leg) {
            DB::table('shift_marketplace_request_legs')->insert([
                'request_id' => $request->id, 'leg_number' => $index + 1, 'shift_occurrence_id' => $leg['occurrence_id'],
                'place_key' => $leg['place_key'], 'from_employee_id' => $leg['from_employee_id'], 'to_employee_id' => $leg['to_employee_id'],
            ]);
        }
    }

    private function expireIfDue(ShiftMarketplaceRequest $request): bool
    {
        if (in_array($request->state, ['approved', 'rejected', 'cancelled', 'withdrawn', 'expired', 'invalid'], true)) {
            return false;
        }
        if (Carbon::parse($request->deadline_at)->gt(now('Europe/Bucharest'))) {
            return false;
        }
        $request->fill(['state' => 'expired', 'decided_at' => now(), 'version' => $request->version + 1])->save();
        if ($request->offer_id !== null) {
            $request->offer()->lockForUpdate()->first()?->fill(['state' => 'closed', 'version' => $request->offer->version + 1])->save();
        }
        $this->broadcast('request.expired', $this->participantIds($request), $request->id, $request->offer_id);

        return true;
    }

    private function expireDueRequests(): void
    {
        ShiftMarketplaceRequest::query()->whereIn('state', ['awaiting_recipient', 'awaiting_participants', 'awaiting_owner', 'pending_approval'])
            ->where('deadline_at', '<=', now('Europe/Bucharest'))->orderBy('deadline_at')->limit(200)->pluck('id')
            ->each(function (string $requestId): void {
                DB::transaction(function () use ($requestId): void {
                    $request = $this->loadRequestWithOfferLock($requestId);
                    $this->expireIfDue($request);
                }, 3);
            });
    }

    private function closeOffersAtCutoff(?int $occurrenceId = null, ?string $placeKey = null): void
    {
        $query = ShiftMarketplaceOffer::query()->with('occurrence.version')->where('state', 'open');
        if ($occurrenceId !== null && $placeKey !== null) {
            $query->where('shift_occurrence_id', $occurrenceId)->where('place_key', $placeKey);
        }
        foreach ($query->get() as $offer) {
            if (now('Europe/Bucharest')->greaterThanOrEqualTo($this->shiftStart($offer->occurrence)->subHours(24))) {
                $offer->fill(['state' => 'closed', 'version' => $offer->version + 1])->save();
            }
        }
    }

    private function closeOfferAfterProposalDecision(ShiftMarketplaceRequest $request): void
    {
        $offer = $request->offer()->lockForUpdate()->first();
        if ($offer === null) {
            return;
        }
        $start = $this->shiftStart($offer->occurrence()->with('version')->firstOrFail());
        $state = now('Europe/Bucharest')->lt($start->copy()->subHours(24)) ? 'open' : 'closed';
        $offer->fill(['state' => $state, 'version' => $offer->version + 1])->save();
    }

    /** @return array<string, mixed> */
    private function offerData(ShiftMarketplaceOffer $offer): array
    {
        $occurrence = $offer->occurrence;

        return [
            'id' => (string) $offer->id, 'kind' => $offer->kind, 'state' => $offer->state,
            'owner' => ['id' => (int) $offer->owner_employee_id, 'name' => $offer->owner?->user?->name],
            'occurrence_id' => (int) $occurrence->id, 'place_id' => (string) $offer->place_key,
            'date' => $occurrence->roster_date->toDateString(), 'shift_code' => $occurrence->definition->code,
            'shift_name' => $occurrence->definition->name, 'starts_local' => substr((string) $occurrence->version->starts_local, 0, 8),
            'ends_local' => substr((string) $occurrence->version->ends_local, 0, 8),
            'deadline_at' => Carbon::parse($offer->deadline_at)->toIso8601String(),
            'cancelled_at' => $offer->cancelled_at === null ? null : Carbon::parse($offer->cancelled_at)->toIso8601String(),
            'eligible_for_offered_place' => null,
            'cancelled_by_user_id' => $offer->cancelled_by_user_id === null ? null : (int) $offer->cancelled_by_user_id,
            'version' => (int) $offer->version,
        ];
    }

    /** @return array<string, mixed> */
    private function requestData(ShiftMarketplaceRequest $request): array
    {
        return [
            'id' => (string) $request->id, 'offer_id' => $request->offer_id, 'offer_state' => $request->offer?->state,
            'kind' => $request->kind, 'state' => $request->state,
            'owner_employee_id' => (int) $request->owner_employee_id, 'proposer_employee_id' => $request->proposer_employee_id === null ? null : (int) $request->proposer_employee_id,
            'recipient_employee_id' => $request->recipient_employee_id === null ? null : (int) $request->recipient_employee_id,
            'deadline_at' => $request->deadline_at->toIso8601String(), 'submitted_at' => $request->submitted_at->toIso8601String(),
            'decided_at' => $request->decided_at?->toIso8601String(),
            'manual_review_required' => (bool) $request->manual_review_required,
            'invalidation_reason' => $request->invalidation_reason,
            'explanation' => $request->kind === 'chain_swap' ? 'Fiecare participant preia tura următorului participant din lanț; toate alocările se aplică împreună după acordul celor trei și aprobarea Asistentei șefe.' : null,
            'validation' => $request->kind === 'chain_swap' ? [
                'status' => in_array($request->state, ['pending_approval', 'approved'], true) ? 'passed_at_submission' : 'validated_at_submission',
                'checked_at' => $request->submitted_at->toIso8601String(),
                'checks' => ['rolul profesional și calificările', 'disponibilitatea participanților', 'repausul și limitele de programare', 'acoperirea cerințelor turelor'],
            ] : null,
            'participants' => $request->participants->map(fn ($participant): array => [
                'employee_id' => (int) $participant->employee_id, 'name' => $participant->employee?->user?->name,
                'role' => $participant->role, 'consent' => $participant->consent,
                'consented_at' => $participant->consented_at?->toIso8601String(),
            ])->all(),
            'legs' => $request->legs->map(fn ($leg): array => [
                'leg_number' => (int) $leg->leg_number, 'occurrence_id' => (int) $leg->shift_occurrence_id, 'place_id' => (string) $leg->place_key,
                'from_employee_id' => (int) $leg->from_employee_id, 'to_employee_id' => (int) $leg->to_employee_id,
                'date' => $leg->occurrence->roster_date->toDateString(), 'shift_code' => $leg->occurrence->definition->code,
                'shift_name' => $leg->occurrence->definition->name, 'starts_local' => substr((string) $leg->occurrence->version->starts_local, 0, 8),
                'ends_local' => substr((string) $leg->occurrence->version->ends_local, 0, 8),
            ])->all(), 'version' => (int) $request->version,
        ];
    }

    /** @return array<int, int> */
    private function participantIds(ShiftMarketplaceRequest $request): array
    {
        return $request->participants->pluck('employee_id')->map(fn ($id): int => (int) $id)->all();
    }

    /** @param array<int, int> $employeeIds */
    private function broadcast(string $event, array $employeeIds, ?string $requestId, ?string $offerId = null, bool $rosterChanged = false, bool $globalEmployees = false): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }
        DB::afterCommit(function () use ($event, $employeeIds, $requestId, $offerId, $rosterChanged, $globalEmployees): void {
            if ($globalEmployees) {
                event(new MarketplaceChanged(0, $event, $requestId, $offerId, $rosterChanged));
            }
            foreach (array_unique($employeeIds) as $employeeId) {
                event(new MarketplaceChanged((int) $employeeId, $event, $requestId, $offerId, $rosterChanged));
            }
            if (in_array($event, ['request.pending_approval', 'request.approved', 'request.invalid', 'request.rejected', 'request.invalidated_after_approval'], true)) {
                event(new MarketplaceChanged(-1, $event, $requestId, $offerId, $rosterChanged));
            }
        });
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return $exception->getCode() === '23505' || str_contains($exception->getMessage(), 'unique');
    }

    public function refreshApprovedInvalidations(): void
    {
        ShiftMarketplaceRequest::query()->where('state', 'approved')->where('manual_review_required', false)
            ->with(['participants', 'legs.occurrence.version'])->orderBy('submitted_at')->chunkById(50, function ($requests): void {
                foreach ($requests as $request) {
                    $legs = $request->legs->map(fn ($leg): array => [
                        'occurrence_id' => (int) $leg->shift_occurrence_id,
                        'place_key' => (string) $leg->place_key,
                        'from_employee_id' => (int) $leg->from_employee_id,
                        'to_employee_id' => (int) $leg->to_employee_id,
                        'roster_date' => $leg->occurrence->roster_date->toDateString(),
                    ])->all();
                    $stillAssigned = true;
                    foreach ($legs as $leg) {
                        $month = substr($leg['roster_date'], 0, 7);
                        $current = MonthlyRoster::query()->whereDate('roster_month', $month.'-01')->first()
                            ?->assignments()->where('shift_occurrence_id', $leg['occurrence_id'])->where('place_key', $leg['place_key'])->value('employee_id');
                        if ((int) $current !== (int) $leg['to_employee_id']) {
                            $stillAssigned = false;
                            break;
                        }
                    }
                    $reason = null;
                    if ($stillAssigned && $this->candidateLegsAreValid($legs, reason: $reason)) {
                        continue;
                    }
                    if (! $stillAssigned) {
                        $reason = 'Alocarea publicată nu mai corespunde schimbului aprobat.';
                    }
                    $updated = ShiftMarketplaceRequest::query()->whereKey($request->id)->where('state', 'approved')->where('manual_review_required', false)
                        ->update([
                            'manual_review_required' => true,
                            'invalidation_reason' => $reason ?? 'Graficul sau eligibilitatea s-a schimbat după aprobarea schimbului.',
                            'invalidated_at' => now(),
                            'updated_at' => now(),
                        ]);
                    if ($updated > 0) {
                        $this->broadcast('request.invalidated_after_approval', $this->participantIds($request), $request->id, $request->offer_id, true);
                    }
                }
            }, 'id');
    }
}
